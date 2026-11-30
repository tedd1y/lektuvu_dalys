<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Vadybininkas');

$manoId = (int)$_SESSION['naudotojo_id'];

// --- Veiksmai (redaguoti / atšaukti) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uzsakymoId = (int)($_POST['uzsakymo_id'] ?? 0);
    $veiksmas   = $_POST['veiksmas'] ?? '';

    try {
        $pdo->beginTransaction();

        // Užsakymas turi būti mano ir dar „Pateiktas“
        $stmt = $pdo->prepare('SELECT busena FROM uzsakymas WHERE uzsakymo_id = ? AND vadybininko_id = ? FOR UPDATE');
        $stmt->execute([$uzsakymoId, $manoId]);
        $busena = $stmt->fetchColumn();

        if ($busena === false) {
            throw new RuntimeException('Užsakymas nerastas.');
        }
        if ($busena !== 'Pateiktas') {
            throw new RuntimeException('Keisti ar atšaukti galima tik užsakymą, kurio būsena „Pateiktas“.');
        }

        if ($veiksmas === 'atsaukti') {
            grazintiLikuti($pdo, $uzsakymoId);
            $pdo->prepare("UPDATE uzsakymas SET busena = 'Atsauktas' WHERE uzsakymo_id = ?")->execute([$uzsakymoId]);
            $pdo->commit();
            grizti('sekme', "Užsakymas Nr. $uzsakymoId atšauktas.", "u$uzsakymoId");
        }

        if ($veiksmas === 'redaguoti') {
            $nauji = $_POST['kiekis'] ?? [];

            $stmt = $pdo->prepare(
                'SELECT up.eilutes_id, up.prekes_id, up.kiekis, up.suma, p.pavadinimas, p.kiekis AS sandelyje
                 FROM uzsakymo_preke up JOIN preke p ON p.prekes_id = up.prekes_id
                 WHERE up.uzsakymo_id = ? FOR UPDATE'
            );
            $stmt->execute([$uzsakymoId]);
            $eilutes = $stmt->fetchAll();

            $liks = 0;
            foreach ($eilutes as $e) {
                $k = (int)($nauji[$e['eilutes_id']] ?? $e['kiekis']);
                if ($k < 0) {
                    throw new RuntimeException('Kiekis negali būti neigiamas.');
                }
                // Užsakytas kiekis jau atimtas iš sandėlio, tad galima turėti iki (likutis + dabar užsakyta)
                $galima = (int)$e['sandelyje'] + (int)$e['kiekis'];
                if ($k > $galima) {
                    throw new RuntimeException('„' . $e['pavadinimas'] . '“ galima užsakyti daugiausiai ' . $galima . ' vnt.');
                }
                if ($k > 0) $liks++;
            }
            if ($liks === 0) {
                throw new RuntimeException('Užsakyme turi likti bent viena dalis. Jei užsakymas nebereikalingas – atšaukite jį.');
            }

            // Vieneto kaina lieka tokia, kokia buvo pateikiant užsakymą
            $atnaujinti = $pdo->prepare('UPDATE uzsakymo_preke SET kiekis = ?, suma = ? WHERE eilutes_id = ?');
            $istrinti   = $pdo->prepare('DELETE FROM uzsakymo_preke WHERE eilutes_id = ?');
            $likutis    = $pdo->prepare('UPDATE preke SET kiekis = kiekis - ? WHERE prekes_id = ?');
            foreach ($eilutes as $e) {
                $k = (int)($nauji[$e['eilutes_id']] ?? $e['kiekis']);
                $likutis->execute([$k - (int)$e['kiekis'], $e['prekes_id']]);   // padidinus – atimam, sumažinus – grąžinam
                if ($k === 0) {
                    $istrinti->execute([$e['eilutes_id']]);
                } else {
                    $vnt = (float)$e['suma'] / (int)$e['kiekis'];
                    $atnaujinti->execute([$k, round($vnt * $k, 2), $e['eilutes_id']]);
                }
            }

            $pdo->prepare('UPDATE uzsakymas SET suma = (SELECT SUM(suma) FROM uzsakymo_preke WHERE uzsakymo_id = ?) WHERE uzsakymo_id = ?')
                ->execute([$uzsakymoId, $uzsakymoId]);

            $pdo->commit();
            grizti('sekme', "Užsakymas Nr. $uzsakymoId atnaujintas.", "u$uzsakymoId");
        }

        throw new RuntimeException('Nežinomas veiksmas.');
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        grizti('klaida', $e->getMessage(), "u$uzsakymoId");
    }
}

// --- Sąrašas ---
$filtras = array_key_exists($_GET['busena'] ?? '', UZSAKYMO_BUSENOS) ? $_GET['busena'] : '';
$q       = trim($_GET['q'] ?? '');
$ieskomasNr = (int)preg_replace('/\D/', '', $q);   // „Nr. 12“, „#12“ → 12

$sql = 'SELECT uzsakymo_id, suma, pateikimo_data, pristatymo_data, busena FROM uzsakymas WHERE vadybininko_id = ?';
$params = [$manoId];
if ($filtras) {
    $sql .= ' AND busena = ?';
    $params[] = $filtras;
}
if ($q !== '') {
    $sql .= ' AND uzsakymo_id = ?';
    $params[] = $ieskomasNr;
}
$sql .= ' ORDER BY pateikimo_data DESC, uzsakymo_id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$uzsakymai = $stmt->fetchAll();

// Visų rodomų užsakymų eilutės viena užklausa
$eilutes = [];
if ($uzsakymai) {
    $ids = array_column($uzsakymai, 'uzsakymo_id');
    $vietos = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT up.eilutes_id, up.uzsakymo_id, up.kiekis, up.suma,
                p.pavadinimas, p.gamintojas, p.modelis, p.kiekis AS sandelyje, p.pristatymo_laikas,
                COALESCE(n.pavadinimas, CONCAT(n.vardas, ' ', n.pavarde)) AS tiekejas
         FROM uzsakymo_preke up
         JOIN preke p ON p.prekes_id = up.prekes_id
         JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
         WHERE up.uzsakymo_id IN ($vietos)
         ORDER BY up.eilutes_id"
    );
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $e) {
        $eilutes[$e['uzsakymo_id']][] = $e;
    }
}

$puslapioPavadinimas = 'Mano užsakymai';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Mano užsakymai</h1>

<?php
// Būsenos filtras – išskleidžiamas sąrašas šalia paieškos, keičiamas iškart
$busenuParinktys = ['' => 'Visos būsenos'] + array_map(fn($b) => $b[0], UZSAKYMO_BUSENOS);
$busenosFiltras = pasirinkimas('busena', 'Būsena', $busenuParinktys, $filtras,
    ['be_etiketes' => true, 'onchange' => 'this.form.submit()', 'class' => 'sm:w-56']);
?>
<?= paieska($q, 'Ieškoti pagal užsakymo Nr.', [], $busenosFiltras,
    $q !== '' || $filtras !== '' ? mygtukas('Rodyti visus', 'tekstinis', ['href' => 'pateikti_uzsakymai.php']) : '') ?>

<?php if (!$uzsakymai): ?>
    <?= tusciaBusena(match (true) {
        $q !== ''      => 'Užsakymas Nr. „' . htmlspecialchars($q) . '“ nerastas.',
        $filtras !== '' => 'Užsakymų su šia būsena nėra.',
        default        => 'Jūs dar nepateikėte nė vieno užsakymo.',
    }) ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Nr.', 'Pateikta', 'Pristatymo data', 'Tiekėjas', 'Būsena', 'Suma' => 'right', 'Detalės' => 'paslepta']) ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($uzsakymai as $u): ?>
                    <?php
                    $id = (int)$u['uzsakymo_id'];
                    $tiekejai = array_unique(array_column($eilutes[$id] ?? [], 'tiekejas'));
                    ?>
                    <tr class="<?= LENTELES_EILUTE ?>">
                        <td class="px-4 py-3 font-semibold"><?= $id ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= date('Y-m-d H:i', strtotime($u['pateikimo_data'])) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= htmlspecialchars($u['pristatymo_data'] ?? '—') ?></td>
                        <td class="px-4 py-3"><?= htmlspecialchars(implode(', ', $tiekejai) ?: '—') ?></td>
                        <td class="px-4 py-3"><?= busenosZenkliukas($u['busena']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums"><?= eur($u['suma']) ?></td>
                        <td class="px-4 py-3 text-right">
                            <?= ikonosMygtukas('akis', "Užsakymo Nr. $id detalės", ['data-atidaryti' => "u$id"]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Popup langai su užsakymo detalėmis -->
    <?php foreach ($uzsakymai as $u): ?>
        <?php
        $id   = (int)$u['uzsakymo_id'];
        $mano = $eilutes[$id] ?? [];
        $galimaKeisti = $u['busena'] === 'Pateiktas';
        ?>
        <?= dialogoPradzia("u$id", "Užsakymas Nr. $id", ['po' => busenosZenkliukas($u['busena'])]) ?>
            <form method="post">
                <input type="hidden" name="uzsakymo_id" value="<?= $id ?>">
                <input type="hidden" name="veiksmas" value="redaguoti">

                <div class="max-h-[60vh] overflow-auto">
                    <table class="<?= LENTELE ?>">
                        <?= lentelesGalva(['Dalis', 'Tiekėjas', 'Pristatymas' => 'right', 'Vnt. kaina' => 'right', 'Kiekis' => 'center', 'Suma' => 'right'], 'sticky top-0') ?>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($mano as $e): ?>
                                <?php $vnt = (float)$e['suma'] / max(1, (int)$e['kiekis']); ?>
                                <tr>
                                    <td class="px-4 py-3">
                                        <div class="font-medium"><?= htmlspecialchars($e['pavadinimas']) ?></div>
                                        <div class="text-xs text-slate-500"><?= htmlspecialchars($e['gamintojas'] ?? '—') ?> · <?= htmlspecialchars($e['modelis'] ?? '—') ?></div>
                                    </td>
                                    <td class="px-4 py-3"><?= htmlspecialchars($e['tiekejas']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600"><?= pristatymoLaikas($e['pristatymo_laikas']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right"><?= eur($vnt) ?></td>
                                    <td class="px-4 py-3">
                                        <?php if ($galimaKeisti): ?>
                                            <?= kiekioLaukas('kiekis[' . (int)$e['eilutes_id'] . ']', (int)$e['kiekis'], 0, (int)$e['sandelyje'] + (int)$e['kiekis']) ?>
                                        <?php else: ?>
                                            <div class="text-center"><?= (int)$e['kiekis'] ?> vnt.</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium"><?= eur($e['suma']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="border-t border-slate-200">
                            <tr>
                                <td colspan="5" class="px-4 py-3 text-right text-slate-500">Iš viso</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold"><?= eur($u['suma']) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <?php if ($galimaKeisti): ?>
                    <?= veiksmuJuosta(
                        mygtukas('Atšaukti užsakymą', 'pavojingas', ['type' => 'submit', 'form' => "atsaukti-$id"])
                        . mygtukas('Išsaugoti pakeitimus'),
                        'Nustačius kiekį 0, dalis pašalinama iš užsakymo.'
                    ) ?>
                <?php endif; ?>
            </form>

            <?php if ($galimaKeisti): ?>
                <form method="post" id="atsaukti-<?= $id ?>"
                      onsubmit="return confirm('Ar tikrai norite atšaukti užsakymą Nr. <?= $id ?>?');">
                    <input type="hidden" name="uzsakymo_id" value="<?= $id ?>">
                    <input type="hidden" name="veiksmas" value="atsaukti">
                </form>
            <?php else: ?>
                <?= dialogoPastaba('Užsakymo, kurio būsena „' . UZSAKYMO_BUSENOS[$u['busena']][0] . '“, keisti ar atšaukti nebegalima.') ?>
            <?php endif; ?>
        <?= dialogoPabaiga() ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
