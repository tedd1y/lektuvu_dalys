<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Tiekejas');

$manoId = (int)$_SESSION['naudotojo_id'];
$q      = trim($_GET['q'] ?? '');

// Grąžina mano dalį arba null (svetimų dalių nei redaguoti, nei trinti negalima)
function manoDalis(PDO $pdo, int $id, int $manoId): ?array {
    $stmt = $pdo->prepare('SELECT * FROM preke WHERE prekes_id = ? AND tiekejo_id = ?');
    $stmt->execute([$id, $manoId]);
    return $stmt->fetch() ?: null;
}

$redaguojamaId = 0;     // > 0, kai išsaugant buvo klaidų – tą popup atidarom iš naujo
$laukai  = null;   // tos dalies įvestos reikšmės
$klaidos = [];

// --- Veiksmai ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id    = (int)($_POST['prekes_id'] ?? 0);
    $dalis = manoDalis($pdo, $id, $manoId);
    if (!$dalis) {
        grizti('klaida', 'Dalis nerasta.');
    }

    if (($_POST['veiksmas'] ?? '') === 'istrinti') {
        // Dalies, kuri jau yra užsakymuose, ištrinti negalima (išliktų užsakymų istorija)
        $stmt = $pdo->prepare('SELECT COUNT(DISTINCT uzsakymo_id) FROM uzsakymo_preke WHERE prekes_id = ?');
        $stmt->execute([$id]);
        $uzsakymu = (int)$stmt->fetchColumn();

        if ($uzsakymu > 0) {
            grizti('klaida', "„{$dalis['pavadinimas']}“ ištrinti negalima, nes ji yra $uzsakymu užsakyme(-uose). "
                . 'Jei nebenorite jos siūlyti, nustatykite kiekį 0.', "d$id");
        }

        $pdo->prepare('DELETE FROM preke WHERE prekes_id = ? AND tiekejo_id = ?')->execute([$id, $manoId]);
        grizti('sekme', "„{$dalis['pavadinimas']}“ ištrinta.");
    }

    if (($_POST['veiksmas'] ?? '') === 'redaguoti') {
        [$laukai, $klaidos, $kaina] = tikrintiDali($pdo, $_POST, $manoId, $id);

        if (!$klaidos) {
            $stmt = $pdo->prepare(
                'UPDATE preke SET pavadinimas = ?, kategorija = ?, gamintojas = ?, modelis = ?, kaina = ?, kiekis = ?, pristatymas = ?
                 WHERE prekes_id = ? AND tiekejo_id = ?'
            );
            $stmt->execute([
                $laukai['pavadinimas'],
                $laukai['kategorija'],
                arbaNull($laukai['gamintojas']),
                arbaNull($laukai['modelis']),
                $kaina,
                (int)$laukai['kiekis'],
                $laukai['pristatymas'],
                $id,
                $manoId,
            ]);
            grizti('sekme', "„{$laukai['pavadinimas']}“ atnaujinta.", "d$id");
        }

        // Klaidos – rodom tą pačią eilutę redagavimo režimu su įvestomis reikšmėmis
        $redaguojamaId = $id;
    }
}

// --- Mano dalys ---
$sql = 'SELECT p.*, COUNT(DISTINCT up.uzsakymo_id) AS uzsakymu
        FROM preke p
        LEFT JOIN uzsakymo_preke up ON up.prekes_id = p.prekes_id
        WHERE p.tiekejo_id = ?';
$params = [$manoId];
if ($q !== '') {
    $sql .= ' AND (p.pavadinimas LIKE ? OR p.gamintojas LIKE ? OR p.modelis LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
$sql .= ' GROUP BY p.prekes_id ORDER BY p.pavadinimas';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dalys = $stmt->fetchAll();

// Formos reikšmės iš DB eilutės
function reiksmes(array $d): array {
    return [
        'pavadinimas' => $d['pavadinimas'],
        'kategorija'  => $d['kategorija'] ?? '',
        'gamintojas'  => $d['gamintojas'] ?? '',
        'modelis'     => $d['modelis'] ?? '',
        'kaina'       => number_format((float)$d['kaina'], 2, ',', ''),
        'kiekis'      => (string)$d['kiekis'],
        'pristatymas' => (string)$d['pristatymas'],
    ];
}

// Dalies formos laukai popup lange. ID unikalūs kiekvienai daliai (pvz. kaina-12).
function dalisLaukai(PDO $pdo, int $id, array $v, array $kl): string {
    $l = fn(string $name, string $etikete, array $p = []) =>
        laukas($name, $etikete, $v[$name], ['id' => "$name-$id", 'klaida' => $kl[$name] ?? null] + $p);

    return $l('pavadinimas', 'Pavadinimas', ['maxlength' => 100, 'required' => true])
        . '<div class="grid gap-4 sm:grid-cols-2">'
        . $l('gamintojas', 'Gamintojas', ['maxlength' => 100])
        . $l('modelis', 'Modelis', ['maxlength' => 100])
        . '</div><div class="grid gap-4 sm:grid-cols-2">'
        . $l('kaina', 'Kaina', ['inputmode' => 'decimal', 'required' => true, 'priedas' => '€'])
        . $l('kiekis', 'Kiekis sandėlyje', ['type' => 'number', 'min' => 0, 'required' => true, 'priedas' => 'vnt.'])
        . '</div><div class="grid gap-4 sm:grid-cols-2">'
        . $l('kategorija', 'Kategorija', ['maxlength' => 100, 'required' => true, 'list' => 'kategorijos'])
        . pasirinkimas('pristatymas', 'Pristatymo laikas', pristatymoParinktys($pdo), $v['pristatymas'],
            ['id' => "pristatymas-$id", 'required' => true, 'klaida' => $kl['pristatymas'] ?? null])
        . '</div>';
}

$puslapioPavadinimas = 'Mano dalys';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Mano siūlomos dalys</h1>

<?= paieska($q, 'Ieškoti tarp savo dalių…') ?>

<?php if (!$dalys): ?>
    <?= tusciaBusena($q !== ''
        ? 'Pagal „' . htmlspecialchars($q) . '“ nieko nerasta. ' . nuorodaTekstu('Rodyti visas', 'dalys.php')
        : 'Jūs dar nesiūlote jokių dalių. ' . nuorodaTekstu('Pridėkite pirmąją →', 'prideti_dalis.php')) ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Pavadinimas', 'Kategorija', 'Gamintojas', 'Modelis', 'Kaina' => 'right', 'Sandėlyje' => 'right', 'Pristatymas' => 'right', 'Užsakymuose' => 'center', 'Veiksmai' => 'paslepta']) ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($dalys as $d): ?>
                    <?php $id = (int)$d['prekes_id']; $pav = $d['pavadinimas']; ?>
                    <tr id="d<?= $id ?>" class="<?= LENTELES_EILUTE ?>">
                        <td class="px-4 py-3 font-medium"><?= htmlspecialchars($pav) ?></td>
                        <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($d['kategorija'] !== '' ? $d['kategorija'] : '—') ?></td>
                        <td class="px-4 py-3"><?= htmlspecialchars($d['gamintojas'] ?? '—') ?></td>
                        <td class="px-4 py-3"><?= htmlspecialchars($d['modelis'] ?? '—') ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right"><?= eur($d['kaina']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <?= (int)$d['kiekis'] > 0 ? (int)$d['kiekis'] . ' vnt.' : '<span class="text-red-600">Nėra</span>' ?>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600"><?= htmlspecialchars($d['pristatymas']) ?></td>
                        <td class="px-4 py-3 text-center text-slate-500"><?= (int)$d['uzsakymu'] ?></td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <div class="flex justify-end gap-1">
                                <?= ikonosMygtukas('redaguoti', "Redaguoti „{$pav}“", ['data-atidaryti' => "redaguoti-$id"]) ?>
                                <?php if ((int)$d['uzsakymu'] === 0): ?>
                                    <form method="post" onsubmit="return confirm(<?= htmlspecialchars(json_encode("Ar tikrai norite ištrinti „{$pav}“?", JSON_UNESCAPED_UNICODE)) ?>);">
                                        <input type="hidden" name="veiksmas" value="istrinti">
                                        <input type="hidden" name="prekes_id" value="<?= $id ?>">
                                        <?= ikonosMygtukas('trinti', "Ištrinti „{$pav}“", ['type' => 'submit'], 'pavojingas') ?>
                                    </form>
                                <?php else: ?>
                                    <?= ikonosMygtukas('trinti', 'Dalis yra užsakymuose, todėl jos ištrinti negalima. Nustatykite kiekį 0.',
                                        ['disabled' => true, 'title' => 'Dalis yra užsakymuose, todėl jos ištrinti negalima. Nustatykite kiekį 0.']) ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Redagavimo popup langai -->
    <?= pasiulymai('kategorijos', kategorijos($pdo)) ?>
    <?php foreach ($dalys as $d): ?>
        <?php
        $id = (int)$d['prekes_id'];
        $suKlaidomis = $id === $redaguojamaId;
        ?>
        <?= dialogoPradzia("redaguoti-$id", 'Redaguoti dalį', ['plotis' => 'max-w-xl', 'atidarytiIskart' => $suKlaidomis]) ?>
            <form method="post" action="dalys.php<?= $q !== '' ? '?q=' . htmlspecialchars(urlencode($q)) : '' ?>" novalidate>
                <input type="hidden" name="veiksmas" value="redaguoti">
                <input type="hidden" name="prekes_id" value="<?= $id ?>">

                <div class="space-y-4 px-6 py-5">
                    <?= dalisLaukai($pdo, $id, $suKlaidomis ? $laukai : reiksmes($d), $suKlaidomis ? $klaidos : []) ?>
                </div>

                <?= veiksmuJuosta(
                    mygtukas('Atšaukti', 'tekstinis', ['type' => 'button', 'data-uzdaryti' => true]) . mygtukas('Išsaugoti')
                ) ?>
            </form>
        <?= dialogoPabaiga() ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
