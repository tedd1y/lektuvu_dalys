<?php
require __DIR__ . '/../includes/bootstrap.php';

tikrintiRole('Vadybininkas');

// Filtrai: pavadinimas, tiekėjas, kategorija, gamintojas, modelis, pristatymas
$pristatymoParinktys = pristatymoParinktys($pdo);
$filtrai = [
    'q'           => trim($_GET['q'] ?? ''),
    'tiekejas'    => (int)($_GET['tiekejas'] ?? 0),
    'kategorija'  => trim($_GET['kategorija'] ?? ''),
    'gamintojas'  => trim($_GET['gamintojas'] ?? ''),
    'modelis'     => trim($_GET['modelis'] ?? ''),
    'pristatymas' => isset($pristatymoParinktys[$_GET['pristatymas'] ?? '']) ? $_GET['pristatymas'] : '',
];
['q' => $q, 'tiekejas' => $tiekejoId, 'kategorija' => $kategorija, 'gamintojas' => $gamintojas,
 'modelis' => $modelis, 'pristatymas' => $pristatymas] = $filtrai;
$filtruota = (bool)array_filter($filtrai);
$rik       = array_key_exists($_GET['rik'] ?? '', DALIU_RIKIAVIMAI) ? $_GET['rik'] : 'kaina';
$dalisId   = (int)($_GET['dalis'] ?? 0);

$dalys    = ieskotiDaliu($pdo, $filtrai, $rik);
$tiekejai = tiekejuParinktys($pdo);

// --- «extend» Palyginti panašias dalis ---
$pasirinkta = $dalisId ? dalisPaieskai($pdo, $dalisId) : null;
$panasios   = $pasirinkta ? panasiosDalys($pdo, $pasirinkta, $rik) : [];

// Nuoroda į šį puslapį, išlaikant filtrus
function nuoroda(array $keisti): string {
    return uzklausosNuoroda($keisti, ['q', 'tiekejas', 'kategorija', 'gamintojas', 'modelis', 'pristatymas', 'rik', 'dalis']);
}

// Visos trys lentelės (lyginama, panašios, rezultatai) – vienodi stulpelių pločiai,
// kad stulpeliai būtų vienas po kitu. table-fixed + <colgroup>.
const DALIU_LENTELE = LENTELE . ' table-fixed min-w-[960px] break-words';
$stulpeliai = '<colgroup>'
    //        Pavadinimas          Kategorija           Tiekėjas             Gamintojas           Modelis
    . '<col style="width:17%"><col style="width:10%"><col style="width:15%"><col style="width:12%"><col style="width:11%">'
    //        Pristatymas          Kaina                Sandėlyje            Veiksmai (2 mygtukai)
    . '<col style="width:11%"><col style="width:11%"><col style="width:10%"><col style="width:7rem">'
    . '</colgroup>';
$galva = $stulpeliai . lentelesGalva(['Pavadinimas', 'Kategorija', 'Tiekėjas', 'Gamintojas', 'Modelis', 'Pristatymas' => 'right', 'Kaina' => 'right', 'Sandėlyje' => 'right', 'Veiksmai' => 'paslepta']);

$puslapioPavadinimas = 'Dalių paieška';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Dalių paieška</h1>

<!-- Filtrai: 6 stulpelių tinklelis – pavadinimas užima 5, „Ieškoti“ tokio pat pločio kaip rikiavimas po juo -->
<form method="get" class="mb-6 grid gap-2 sm:grid-cols-2 lg:grid-cols-6">
    <?php if ($pasirinkta): ?>
        <!-- keičiant filtrus palyginimas lieka atidarytas -->
        <input type="hidden" name="dalis" value="<?= (int)$pasirinkta['prekes_id'] ?>">
    <?php endif; ?>
    <div class="flex gap-2 sm:col-span-2 lg:col-span-5">
        <?= paieskosLaukas('q', $q, 'Ieškoti pagal pavadinimą…', ['class' => 'flex-1 py-2.5 text-base', 'autofocus' => $q === '' && !$pasirinkta]) ?>
        <?php if ($filtruota): ?>
            <?= ikonosMygtukas('uzdaryti', 'Išvalyti filtrus', ['href' => nuoroda(['q' => null, 'tiekejas' => null, 'kategorija' => null, 'gamintojas' => null, 'modelis' => null, 'pristatymas' => null]), 'class' => 'h-auto w-11']) ?>
        <?php endif; ?>
    </div>
    <?= mygtukas('Ieškoti', 'pagrindinis', ['class' => 'w-full sm:col-span-2 lg:col-span-1']) ?>

    <?= ieskomasPasirinkimas('tiekejas', 'Tiekėjas', ['' => 'Visi tiekėjai'] + $tiekejai, $tiekejoId ? (string)$tiekejoId : '',
        ['be_etiketes' => true, 'pateikti' => true]) ?>
    <?= paieskosLaukas('kategorija', $kategorija, 'Kategorija', ['list' => 'kategorijos']) ?>
    <?= paieskosLaukas('gamintojas', $gamintojas, 'Gamintojas') ?>
    <?= paieskosLaukas('modelis', $modelis, 'Modelis') ?>
    <?= pasirinkimas('pristatymas', 'Pristatymas', ['' => 'Visi pristatymai'] + $pristatymoParinktys, $pristatymas,
        ['be_etiketes' => true, 'onchange' => 'this.form.submit()']) ?>
    <?= pasirinkimas('rik', 'Rikiuoti', array_map(fn($r) => $r[0], DALIU_RIKIAVIMAI), $rik,
        ['be_etiketes' => true, 'onchange' => 'this.form.submit()']) ?>
    <?= pasiulymai('kategorijos', kategorijos($pdo)) ?>
</form>

<?php if ($dalisId && !$pasirinkta): ?>
    <?= pranesimas('Tokia dalis nerasta.', 'klaida') ?>
<?php endif; ?>

<?php
// Pigiausia kaina palyginime – paryškinama žaliai (tik kai yra su kuo lyginti)
$pigiausia = $pasirinkta && $panasios ? min(array_column([$pasirinkta, ...$panasios], 'kaina')) : null;

// Viena prekės eilutė – naudojama visose trijose lentelėse.
// $suPalyginimu – rodyti mygtuką „Palyginti“ (tik bendrame sąraše)
$eilute = function (array $d, string $klase = LENTELES_EILUTE, bool $suPalyginimu = false) use ($pigiausia): string {
    $pigi = $pigiausia !== null && (float)$d['kaina'] == (float)$pigiausia;
    $palyginti = $suPalyginimu
        ? ikonosMygtukas('svarstykles', 'Palyginti „' . $d['pavadinimas'] . '“ su kitų tiekėjų dalimis',
            ['href' => nuoroda(['dalis' => (int)$d['prekes_id']])])
        : '';
    return '<tr class="' . $klase . '">'
        . '<td class="px-4 py-3 font-medium text-slate-800">' . htmlspecialchars($d['pavadinimas']) . '</td>'
        . '<td class="px-4 py-3 text-slate-600">' . htmlspecialchars($d['kategorija'] !== '' ? $d['kategorija'] : '—') . '</td>'
        . '<td class="px-4 py-3">' . nuorodaTekstu($d['tiekejas'], 'tiekejai.php?id=' . (int)$d['tiekejo_id']) . '</td>'
        . '<td class="px-4 py-3 text-slate-600">' . htmlspecialchars($d['gamintojas'] ?? '—') . '</td>'
        . '<td class="px-4 py-3 text-slate-600">' . htmlspecialchars($d['modelis'] ?? '—') . '</td>'
        . '<td class="whitespace-nowrap px-4 py-3 text-right text-slate-600">' . htmlspecialchars($d['pristatymas']) . '</td>'
        . '<td class="whitespace-nowrap px-4 py-3 text-right ' . ($pigi ? 'font-semibold text-green-700' : 'font-medium') . '">' . eur($d['kaina']) . '</td>'
        . '<td class="whitespace-nowrap px-4 py-3 text-right">' . likutis($d) . '</td>'
        . '<td class="px-4 py-3"><div class="flex items-center justify-end gap-2">' . $palyginti . krepselioMygtukas($d, $d['tiekejas']) . '</div></td>'
        . '</tr>';
};
?>

<?php if ($pasirinkta): ?>
    <!-- Palyginimas: pasirinkta prekė, po ja – panašių prekių lentelė -->
    <section class="mb-6 border border-primary-200 bg-white">
        <div class="flex items-center justify-between gap-4 border-b border-slate-200 px-4 py-3">
            <h2 class="text-lg font-semibold">Lyginama prekė</h2>
            <?= ikonosMygtukas('uzdaryti', 'Uždaryti palyginimą', ['href' => nuoroda(['dalis' => null])], 'begarsis') ?>
        </div>
        <div class="overflow-x-auto">
            <table class="<?= DALIU_LENTELE ?>">
                <?= $galva ?>
                <tbody><?= $eilute($pasirinkta, 'bg-primary-50') ?></tbody>
            </table>
        </div>
    </section>

    <section class="mb-10 border border-slate-200 bg-white">
        <h2 class="border-b border-slate-200 px-4 py-3 text-lg font-semibold">Panašios prekės</h2>
        <?php if ($panasios): ?>
            <div class="overflow-x-auto">
                <table class="<?= DALIU_LENTELE ?>">
                    <?= $galva ?>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($panasios as $d): ?><?= $eilute($d) ?><?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="px-4 py-6 text-center text-sm text-slate-500">Panašių dalių nėra.</p>
        <?php endif; ?>
    </section>

<?php elseif (!$dalys): ?>
    <?= tusciaBusena($filtruota ? 'Pagal pasirinktus filtrus dalių nerasta.' : 'Dalių sistemoje kol kas nėra.') ?>

<?php else: ?>
    <!-- Visų dalių sąrašas – kai neatidarytas palyginimas -->
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= DALIU_LENTELE ?>">
            <?= $galva ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($dalys as $d): ?><?= $eilute($d, LENTELES_EILUTE, true) ?><?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
