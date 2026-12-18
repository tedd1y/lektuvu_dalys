<?php
require __DIR__ . '/../includes/bootstrap.php';

tikrintiRole('Tiekejas');

$manoId = (int)$_SESSION['naudotojo_id'];

// --- «extend» Pakeisti užsakymo būseną ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uzsakymoId = (int)($_POST['uzsakymo_id'] ?? 0);
    $nauja      = $_POST['busena'] ?? '';

    try {
        $buvusi = keistiBusena($pdo, $uzsakymoId, $nauja, $manoId);
    } catch (RuntimeException $e) {
        grizti('klaida', $e->getMessage(), "u$uzsakymoId");
    }
    grizti('sekme', "Užsakymas Nr. $uzsakymoId " . PEREJIMAI[$buvusi][$nauja][1] . '.', "u$uzsakymoId");
}

// --- Peržiūrėti gautus užsakymus ---
$filtras = array_key_exists($_GET['busena'] ?? '', UZSAKYMO_BUSENOS) ? $_GET['busena'] : '';

$uzsakymai       = tiekejoUzsakymai($pdo, $manoId, $filtras);
$eilutes         = uzsakymuEilutes($pdo, array_column($uzsakymai, 'uzsakymo_id'));   // visos – matosi ir kitų tiekėjų dalys
$kiekPagalBusena = tiekejoBusenuSkaiciai($pdo, $manoId);

$puslapioPavadinimas = 'Gauti užsakymai';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Gauti užsakymai</h1>

<nav class="mb-6 flex flex-wrap gap-2">
    <?= filtras('Visi', array_sum($kiekPagalBusena), 'gauti_uzsakymai.php', $filtras === '') ?>
    <?php foreach (busenuParinktys(true) as $raktas => $tekstas): ?>
        <?= filtras($tekstas, (int)($kiekPagalBusena[$raktas] ?? 0), "?busena=$raktas", $filtras === $raktas) ?>
    <?php endforeach; ?>
</nav>

<?php if (!$uzsakymai): ?>
    <?= tusciaBusena($filtras ? 'Užsakymų su šia būsena nėra.' : 'Kol kas negavote nė vieno užsakymo.') ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Nr.', 'Pateikta', 'Pristatymas', 'Užsakovas', 'Būsena', 'Suma' => 'right', 'Detalės' => 'paslepta']) ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($uzsakymai as $u): ?>
                    <?php
                    $id    = (int)$u['uzsakymo_id'];
                    $manos = array_filter($eilutes[$id] ?? [], fn($e) => (int)$e['tiekejo_id'] === $manoId);
                    ?>
                    <tr class="<?= LENTELES_EILUTE ?>">
                        <td class="px-4 py-3 font-semibold"><?= $id ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= date('Y-m-d H:i', strtotime($u['pateikimo_data'])) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= htmlspecialchars($u['pristatymo_data'] ?? '—') ?></td>
                        <td class="px-4 py-3"><?= htmlspecialchars($u['uzsakovas']) ?></td>
                        <td class="px-4 py-3"><?= busenosZenkliukas($u['busena'], true) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums"><?= eur(array_sum(array_column($manos, 'suma'))) ?></td>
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
        $id     = (int)$u['uzsakymo_id'];
        $visos  = $eilutes[$id] ?? [];
        $manos  = array_values(array_filter($visos, fn($e) => (int)$e['tiekejo_id'] === $manoId));
        $misrus = count($manos) !== count($visos);
        $manoSuma = array_sum(array_column($manos, 'suma'));
        $veiksmai = $misrus ? [] : (PEREJIMAI[$u['busena']] ?? []);
        $po = '<div class="flex flex-wrap items-center gap-3 text-sm text-slate-500">'
            . '<span>Pateikta ' . date('Y-m-d H:i', strtotime($u['pateikimo_data'])) . '</span>'
            . ($u['pristatymo_data'] ? '<span>Pristatymas ' . htmlspecialchars($u['pristatymo_data']) . '</span>' : '')
            . busenosZenkliukas($u['busena'], true) . '</div>';
        ?>
        <?= dialogoPradzia("u$id", "Užsakymas Nr. $id", ['po' => $po]) ?>
            <!-- Užsakovas -->
            <div class="grid gap-x-8 gap-y-1 border-b border-slate-200 bg-slate-50 px-6 py-4 text-sm sm:grid-cols-2">
                <div><span class="text-slate-500">Vadybininkas:</span> <?= htmlspecialchars($u['vardas'] . ' ' . $u['pavarde']) ?></div>
                <div><span class="text-slate-500">Įmonė:</span> <?= htmlspecialchars($u['imone'] ?? '—') ?></div>
                <div><span class="text-slate-500">El. paštas:</span> <?= nuorodaTekstu($u['pastas'], 'mailto:' . $u['pastas']) ?></div>
                <div><span class="text-slate-500">Telefonas:</span> <?= htmlspecialchars($u['telefonas'] ?? '—') ?></div>
            </div>

            <div class="max-h-[50vh] overflow-auto">
                <table class="<?= LENTELE ?>">
                    <?= lentelesGalva(['Dalis', 'Vnt. kaina' => 'right', 'Užsakyta' => 'center', 'Liko sandėlyje' => 'right', 'Suma' => 'right'], 'sticky top-0') ?>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($manos as $e): ?>
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="font-medium"><?= htmlspecialchars($e['pavadinimas']) ?></div>
                                    <div class="text-xs text-slate-500"><?= htmlspecialchars($e['gamintojas'] ?? '—') ?> · <?= htmlspecialchars($e['modelis'] ?? '—') ?></div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right"><?= eur((float)$e['suma'] / max(1, (int)$e['kiekis'])) ?></td>
                                <td class="whitespace-nowrap px-4 py-3 text-center"><?= (int)$e['kiekis'] ?> vnt.</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right text-slate-500"><?= (int)$e['sandelyje'] ?> vnt.</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-medium"><?= eur($e['suma']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="border-t border-slate-200">
                        <tr>
                            <td colspan="4" class="px-4 py-3 text-right text-slate-500">Iš viso</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold"><?= eur($manoSuma) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <?php if ($misrus): ?>
                <?= dialogoPastaba('Šiame užsakyme yra ir kitų tiekėjų dalių, todėl rodomos tik jūsų dalys, o būsenos keisti negalima.', 'ispejimas') ?>
            <?php elseif ($veiksmai): ?>
                <form method="post">
                    <input type="hidden" name="uzsakymo_id" value="<?= $id ?>">
                    <?php
                    $mygtukai = '';
                    foreach ($veiksmai as $nauja => [$tekstas]) {
                        $mygtukai .= $nauja === 'Atsauktas'
                            ? mygtukas($tekstas, 'pavojingas', ['name' => 'busena', 'value' => $nauja,
                                  'onclick' => "return confirm('Ar tikrai norite atmesti užsakymą Nr. $id?')"])
                            : mygtukas($tekstas, 'pagrindinis', ['name' => 'busena', 'value' => $nauja]);
                    }
                    ?>
                    <?= veiksmuJuosta($mygtukai) ?>
                </form>
            <?php else: ?>
                <?= dialogoPastaba('Užsakymas užbaigtas, jo būsenos keisti nebegalima.') ?>
            <?php endif; ?>
        <?= dialogoPabaiga() ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
