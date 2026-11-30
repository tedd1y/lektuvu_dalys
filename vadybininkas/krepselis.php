<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Vadybininkas');

// --- Užsakymo pateikimas ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Iš naršyklės ateina tik [{id, kiekis}, ...] – kainos ir likučiai imami iš DB
    $duomenys = json_decode($_POST['krepselis'] ?? '', true);
    if (!is_array($duomenys) || !$duomenys) {
        grizti('klaida', 'Krepšelis tuščias.');
    }

    $kiekiai = [];
    foreach ($duomenys as $eil) {
        $id = (int)($eil['id'] ?? 0);
        $k  = (int)($eil['kiekis'] ?? 0);
        if ($id <= 0 || $k <= 0) {
            grizti('klaida', 'Neteisingi krepšelio duomenys.');
        }
        $kiekiai[$id] = ($kiekiai[$id] ?? 0) + $k;
    }

    try {
        $pdo->beginTransaction();

        $vietos = implode(',', array_fill(0, count($kiekiai), '?'));
        $stmt = $pdo->prepare("SELECT prekes_id, tiekejo_id, pavadinimas, kaina, kiekis, pristatymas FROM preke WHERE prekes_id IN ($vietos) FOR UPDATE");
        $stmt->execute(array_keys($kiekiai));
        $prekes = array_column($stmt->fetchAll(), null, 'prekes_id');

        // Kiekvienam tiekėjui – atskiras užsakymas (būseną keičia tas tiekėjas)
        $pagalTiekeja = [];
        foreach ($kiekiai as $id => $k) {
            if (!isset($prekes[$id])) {
                throw new RuntimeException('Viena iš krepšelio dalių nebeegzistuoja. Pašalinkite ją ir bandykite dar kartą.');
            }
            if ($k > (int)$prekes[$id]['kiekis']) {
                throw new RuntimeException('„' . $prekes[$id]['pavadinimas'] . '“ sandėlyje liko tik ' . (int)$prekes[$id]['kiekis'] . ' vnt.');
            }
            $pagalTiekeja[$prekes[$id]['tiekejo_id']][$id] = $k;
        }

        $naujasUzsakymas = $pdo->prepare("INSERT INTO uzsakymas (vadybininko_id, suma, pristatymo_data, busena) VALUES (?, ?, ?, 'Pateiktas')");
        $naujaEilute     = $pdo->prepare('INSERT INTO uzsakymo_preke (uzsakymo_id, prekes_id, kiekis, suma) VALUES (?, ?, ?, ?)');
        $mazintiLikuti   = $pdo->prepare('UPDATE preke SET kiekis = kiekis - ? WHERE prekes_id = ?');
        $sukurti = [];

        foreach ($pagalTiekeja as $eilutes) {
            $suma = 0;
            foreach ($eilutes as $id => $k) {
                $suma += round($k * (float)$prekes[$id]['kaina'], 2);
            }
            // Užsakymas pristatomas, kai atkeliauja ilgiausiai keliaujanti dalis:
            // max(pristatymo laikų) darbo dienomis nuo šiandien
            // (iš intervalo imama viršutinė riba: „4 - 5 d.“ → 5, „8+ d.“ → 8)
            $laikai = array_filter(array_map(fn($id) => pristatymoDienos($prekes[$id]['pristatymas']), array_keys($eilutes)));
            $pristatymoData = $laikai ? poDarboDienu((int)max($laikai))->format('Y-m-d') : null;

            $naujasUzsakymas->execute([$_SESSION['naudotojo_id'], $suma, $pristatymoData]);
            $uzsakymoId = (int)$pdo->lastInsertId();
            $sukurti[] = $uzsakymoId;

            foreach ($eilutes as $id => $k) {
                $naujaEilute->execute([$uzsakymoId, $id, $k, round($k * (float)$prekes[$id]['kaina'], 2)]);
                $mazintiLikuti->execute([$k, $id]);   // dalys rezervuojamos iškart pateikus
            }
        }

        $pdo->commit();
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        grizti('klaida', $e->getMessage());
    }

    $nr = implode(', ', $sukurti);
    $_SESSION['isvalyti_krepseli'] = true;
    grizti('sekme', count($sukurti) === 1
        ? "Užsakymas Nr. $nr pateiktas sėkmingai."
        : 'Pateikti ' . count($sukurti) . " užsakymai (po vieną kiekvienam tiekėjui): Nr. $nr.");
}

$isvalyti = !empty($_SESSION['isvalyti_krepseli']);
unset($_SESSION['isvalyti_krepseli']);

$puslapioPavadinimas = 'Krepšelis';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Krepšelis</h1>

<div id="tuscias" class="hidden">
    <?= tusciaBusena('Krepšelis tuščias. ' . nuorodaTekstu('Ieškoti dalių →', 'daliu_paieska.php')) ?>
</div>

<div id="turinys" class="hidden">
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Dalis', 'Tiekėjas', 'Vnt. kaina' => 'right', 'Kiekis' => 'center', 'Suma' => 'right', 'Pašalinti' => 'paslepta']) ?>
            <tbody id="eilutes" class="divide-y divide-slate-100"></tbody>
            <tfoot class="border-t-2 border-slate-200 bg-slate-50">
                <tr>
                    <td colspan="3" class="px-4 py-3 font-semibold">Iš viso</td>
                    <td id="viso-vnt" class="px-4 py-3 text-center font-semibold tabular-nums"></td>
                    <td id="viso-suma" class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums"></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="mt-4 flex justify-end gap-2">
        <?= mygtukas('Išvalyti krepšelį', 'tekstinis', ['type' => 'button', 'id' => 'isvalyti']) ?>
        <form method="post" id="uzsakymo-forma">
            <input type="hidden" name="krepselis" id="krepselio-duomenys">
            <?= mygtukas('Pateikti užsakymą') ?>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    <?php if ($isvalyti): ?>
    Krepselis.isvalyti();
    <?php endif; ?>

    const eur = n => n.toLocaleString('lt-LT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function piesti() {
        const prekes = Krepselis.gauti();
        document.getElementById('tuscias').classList.toggle('hidden', prekes.length > 0);
        document.getElementById('turinys').classList.toggle('hidden', prekes.length === 0);

        document.getElementById('eilutes').innerHTML = prekes.map(p => `
            <tr class="<?= LENTELES_EILUTE ?>">
                <td class="px-4 py-3">
                    <div class="font-medium text-slate-800">${esc(p.pavadinimas)}</div>
                    <div class="text-xs text-slate-500">${esc(p.gamintojas || '—')} · ${esc(p.modelis || '—')}</div>
                </td>
                <td class="px-4 py-3 text-slate-600">${esc(p.tiekejas)}</td>
                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">${eur(p.kaina)}</td>
                <td class="px-4 py-3">
                    <div class="mx-auto flex w-fit items-center border border-slate-300 bg-white">
                        <button type="button" data-minus="${p.id}" aria-label="Mažinti" class="px-3 py-1 text-lg leading-none hover:bg-slate-100 disabled:text-slate-300 disabled:hover:bg-transparent" ${p.kiekis <= 1 ? 'disabled' : ''}>−</button>
                        <span class="w-10 text-center tabular-nums">${p.kiekis}</span>
                        <button type="button" data-plius="${p.id}" aria-label="Didinti" class="px-3 py-1 text-lg leading-none hover:bg-slate-100 disabled:text-slate-300 disabled:hover:bg-transparent" ${p.kiekis >= p.sandelyje ? 'disabled' : ''}>+</button>
                    </div>
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums">${eur(p.kaina * p.kiekis)}</td>
                <td class="px-4 py-3 text-right">
                    <?= ikonosMygtukas('uzdaryti', 'Pašalinti', ['data-salinti' => '${p.id}'], 'pavojingas') ?>
                </td>
            </tr>`).join('');

        document.getElementById('viso-vnt').textContent = prekes.reduce((s, p) => s + p.kiekis, 0) + ' vnt.';
        document.getElementById('viso-suma').textContent = eur(prekes.reduce((s, p) => s + p.kaina * p.kiekis, 0));
    }

    document.getElementById('eilutes').addEventListener('click', e => {
        const b = e.target.closest('button');
        if (!b) return;
        const p = id => Krepselis.gauti().find(x => x.id === parseInt(id, 10));
        if (b.dataset.plius)   Krepselis.nustatytiKieki(parseInt(b.dataset.plius, 10), p(b.dataset.plius).kiekis + 1);
        if (b.dataset.minus)   Krepselis.nustatytiKieki(parseInt(b.dataset.minus, 10), p(b.dataset.minus).kiekis - 1);
        if (b.dataset.salinti) Krepselis.pasalinti(parseInt(b.dataset.salinti, 10));
    });

    document.getElementById('isvalyti').addEventListener('click', () => {
        if (confirm('Išvalyti visą krepšelį?')) Krepselis.isvalyti();
    });

    document.getElementById('uzsakymo-forma').addEventListener('submit', e => {
        const prekes = Krepselis.gauti();
        if (!prekes.length) { e.preventDefault(); return; }
        document.getElementById('krepselio-duomenys').value =
            JSON.stringify(prekes.map(p => ({ id: p.id, kiekis: p.kiekis })));
    });

    document.addEventListener('krepselis:pasikeite', piesti);
    piesti();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
