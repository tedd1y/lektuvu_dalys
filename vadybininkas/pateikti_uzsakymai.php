<?php
require __DIR__ . '/../includes/bootstrap.php';

tikrintiRole('Vadybininkas');

$manoId = (int)$_SESSION['naudotojo_id'];

// --- Veiksmai (redaguoti / atšaukti) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uzsakymoId = (int)($_POST['uzsakymo_id'] ?? 0);
    $veiksmas   = $_POST['veiksmas'] ?? '';

    try {
        match ($veiksmas) {
            'atsaukti'  => atsauktiUzsakyma($pdo, $uzsakymoId, $manoId),
            'redaguoti' => redaguotiUzsakyma($pdo, $uzsakymoId, $manoId, (array)($_POST['kiekis'] ?? [])),
            default     => throw new RuntimeException('Nežinomas veiksmas.'),
        };
    } catch (RuntimeException $e) {
        grizti('klaida', $e->getMessage(), "u$uzsakymoId");
    }
    grizti('sekme', "Užsakymas Nr. $uzsakymoId " . ($veiksmas === 'atsaukti' ? 'atšauktas.' : 'atnaujintas.'), "u$uzsakymoId");
}

// --- Sąrašas ---
$filtras = array_key_exists($_GET['busena'] ?? '', UZSAKYMO_BUSENOS) ? $_GET['busena'] : '';
$q       = trim($_GET['q'] ?? '');
$ieskomasNr = $q !== '' ? (int)preg_replace('/\D/', '', $q) : null;   // „Nr. 12“, „#12“ → 12

$uzsakymai = vadybininkoUzsakymai($pdo, $manoId, $filtras, $ieskomasNr);
$eilutes   = uzsakymuEilutes($pdo, array_column($uzsakymai, 'uzsakymo_id'));

$puslapioPavadinimas = 'Mano užsakymai';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Mano užsakymai</h1>

<?php
// Būsenos filtras – išskleidžiamas sąrašas šalia paieškos, keičiamas iškart
$busenuParinktys = ['' => 'Visos būsenos'] + busenuParinktys();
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
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600"><?= htmlspecialchars($e['pristatymas']) ?></td>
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
                        . mygtukas('Išsaugoti pakeitimus')
                    ) ?>
                <?php endif; ?>
            </form>

            <?php if ($galimaKeisti): ?>
                <form method="post" id="atsaukti-<?= $id ?>"
                      onsubmit="return confirm('Ar tikrai norite atšaukti užsakymą Nr. <?= $id ?>?');">
                    <input type="hidden" name="uzsakymo_id" value="<?= $id ?>">
                    <input type="hidden" name="veiksmas" value="atsaukti">
                </form>
            <?php endif; ?>
        <?= dialogoPabaiga() ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
