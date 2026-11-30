<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Vadybininkas');

// Filtrai: pavadinimas, tiekėjas, gamintojas, modelis
$q          = trim($_GET['q'] ?? '');
$tiekejoId  = (int)($_GET['tiekejas'] ?? 0);
$gamintojas = trim($_GET['gamintojas'] ?? '');
$modelis    = trim($_GET['modelis'] ?? '');
$pristatymoParinktys = pristatymoParinktys($pdo);
$pristatymas = isset($pristatymoParinktys[$_GET['pristatymas'] ?? '']) ? $_GET['pristatymas'] : '';
$filtruota  = $q !== '' || $tiekejoId || $gamintojas !== '' || $modelis !== '' || $pristatymas !== '';
$dalisId = (int)($_GET['dalis'] ?? 0);

// raktas => [tekstas sąraše, ORDER BY]
$rikiavimai = [
    'kaina'        => ['Kaina: nuo mažiausios',     'p.kaina ASC, p.pavadinimas ASC'],
    'kaina_desc'   => ['Kaina: nuo didžiausios',    'p.kaina DESC, p.pavadinimas ASC'],
    'pavadinimas'  => ['Pavadinimas: A–Z',          'p.pavadinimas ASC, p.kaina ASC'],
    'pavadinimas_desc' => ['Pavadinimas: Z–A',      'p.pavadinimas DESC, p.kaina ASC'],
    'pristatymas'  => ['Greičiausias pristatymas',  'p.pristatymas ASC, p.kaina ASC'],   // ENUM rikiuojamas pagal eilės tvarką
    'gamintojas'   => ['Gamintojas: A–Z',           'p.gamintojas IS NULL, p.gamintojas ASC, p.kaina ASC'],
    'modelis'      => ['Modelis: A–Z',              'p.modelis IS NULL, p.modelis ASC, p.kaina ASC'],
];
$rik = array_key_exists($_GET['rik'] ?? '', $rikiavimai) ? $_GET['rik'] : 'kaina';
$orderBy = $rikiavimai[$rik][1];

$laukai = 'p.prekes_id, p.pavadinimas, p.gamintojas, p.modelis, p.kaina, p.kiekis, p.pristatymas, p.tiekejo_id,
           COALESCE(n.pavadinimas, CONCAT(n.vardas, " ", n.pavarde)) AS tiekejas';

function likeReiksme(string $s): string {
    return '%' . addcslashes($s, '%_\\') . '%';
}

// --- Paieška pagal filtrus (be filtrų – visos dalys) ---
$salygos = ['1'];
$params  = [];
if ($q !== '')          { $salygos[] = 'p.pavadinimas LIKE ?'; $params[] = likeReiksme($q); }
if ($tiekejoId)         { $salygos[] = 'p.tiekejo_id = ?';     $params[] = $tiekejoId; }
if ($gamintojas !== '') { $salygos[] = 'p.gamintojas LIKE ?';  $params[] = likeReiksme($gamintojas); }
if ($modelis !== '')    { $salygos[] = 'p.modelis LIKE ?';     $params[] = likeReiksme($modelis); }
if ($pristatymas !== '') { $salygos[] = 'p.pristatymas = ?';   $params[] = $pristatymas; }

$stmt = $pdo->prepare(
    "SELECT $laukai
     FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
     WHERE " . implode(' AND ', $salygos) . "
     ORDER BY $orderBy"
);
$stmt->execute($params);
$dalys = $stmt->fetchAll();

// Tiekėjų sąrašas filtrui
$tiekejai = $pdo->query(
    "SELECT naudotojo_id, COALESCE(pavadinimas, CONCAT(vardas, ' ', pavarde)) AS pav
     FROM naudotojas WHERE tipas = 'Tiekejas' ORDER BY pav"
)->fetchAll(PDO::FETCH_KEY_PAIR);

// --- «extend» Palyginti panašias dalis ---
$pasirinkta = null;
$panasios   = [];

if ($dalisId) {
    $stmt = $pdo->prepare("SELECT $laukai FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id WHERE p.prekes_id = ?");
    $stmt->execute([$dalisId]);
    $pasirinkta = $stmt->fetch() ?: null;
}

if ($pasirinkta) {
    // Pavadinimo žodžiai (bent 3 raidės) – kiekvienas sutapęs žodis didina panašumą
    $zodziai = array_unique(array_filter(
        preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($pasirinkta['pavadinimas'])),
        fn($z) => mb_strlen($z) >= 3
    ));

    $balas  = [];
    $params = [];
    foreach (array_values($zodziai) as $i => $z) {
        $balas[]        = "(p.pavadinimas LIKE :z$i)";
        $params["z$i"] = likeReiksme($z);
    }
    // Tas pats modelis ar gamintojas – stiprus panašumo požymis
    // (COALESCE, nes palyginimas su NULL grąžintų NULL ir „sugadintų“ visą sumą)
    $balas[] = 'COALESCE(p.modelis = :modelis, 0) * 3';
    $balas[] = 'COALESCE(p.gamintojas = :gamintojas, 0)';
    $params['modelis']    = $pasirinkta['modelis'];
    $params['gamintojas'] = $pasirinkta['gamintojas'];
    $params['tiekejas']   = $pasirinkta['tiekejo_id'];

    $balasSql = implode(' + ', $balas);
    $stmt = $pdo->prepare(
        "SELECT * FROM (
             SELECT $laukai, ($balasSql) AS panasumas
             FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
             WHERE p.tiekejo_id <> :tiekejas
         ) x
         WHERE panasumas > 0
         ORDER BY " . str_replace('p.', 'x.', $orderBy) . "
         LIMIT 20"
    );
    $stmt->execute($params);
    $panasios = $stmt->fetchAll();
}

// Pagalbinės funkcijos
function nuoroda(array $keisti): string {
    $esami = array_intersect_key($_GET, array_flip(['q', 'tiekejas', 'gamintojas', 'modelis', 'pristatymas', 'rik', 'dalis']));
    $p = array_merge($esami, $keisti);
    return '?' . http_build_query(array_filter($p, fn($v) => $v !== null && $v !== ''));
}

$puslapioPavadinimas = 'Dalių paieška';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Dalių paieška</h1>

<!-- Filtrai: 5 stulpelių tinklelis – pavadinimas užima 4, „Ieškoti“ tokio pat pločio kaip rikiavimas po juo -->
<form method="get" class="mb-6 grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
    <?php if ($pasirinkta): ?>
        <!-- keičiant filtrus palyginimas lieka atidarytas -->
        <input type="hidden" name="dalis" value="<?= (int)$pasirinkta['prekes_id'] ?>">
    <?php endif; ?>
    <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
        <?= paieskosLaukas('q', $q, 'Ieškoti pagal pavadinimą…', ['class' => 'flex-1 py-2.5 text-base', 'autofocus' => $q === '' && !$pasirinkta]) ?>
        <?php if ($filtruota): ?>
            <?= ikonosMygtukas('uzdaryti', 'Išvalyti filtrus', ['href' => nuoroda(['q' => null, 'tiekejas' => null, 'gamintojas' => null, 'modelis' => null, 'pristatymas' => null]), 'class' => 'h-auto w-11']) ?>
        <?php endif; ?>
    </div>
    <?= mygtukas('Ieškoti', 'pagrindinis', ['class' => 'w-full sm:col-span-2 lg:col-span-1']) ?>

    <?= ieskomasPasirinkimas('tiekejas', 'Tiekėjas', ['' => 'Visi tiekėjai'] + $tiekejai, $tiekejoId ? (string)$tiekejoId : '',
        ['be_etiketes' => true, 'pateikti' => true]) ?>
    <?= paieskosLaukas('gamintojas', $gamintojas, 'Gamintojas') ?>
    <?= paieskosLaukas('modelis', $modelis, 'Modelis') ?>
    <?= pasirinkimas('pristatymas', 'Pristatymas', ['' => 'Bet koks pristatymas'] + $pristatymoParinktys, $pristatymas,
        ['be_etiketes' => true, 'onchange' => 'this.form.submit()']) ?>
    <?= pasirinkimas('rik', 'Rikiuoti', array_map(fn($r) => $r[0], $rikiavimai), $rik,
        ['be_etiketes' => true, 'onchange' => 'this.form.submit()']) ?>
</form>

<?php if ($dalisId && !$pasirinkta): ?>
    <?= pranesimas('Tokia dalis nerasta.', 'klaida') ?>
<?php endif; ?>

<!-- Palyginimas -->
<?php if ($pasirinkta): ?>
    <?php
    $visos     = array_merge([$pasirinkta], $panasios);
    $pigiausia = min(array_column($visos, 'kaina'));
    ?>
    <section class="mb-10 border border-primary-200 bg-white">
        <div class="flex items-center justify-between gap-4 border-b border-slate-200 px-4 py-3">
            <h2 class="text-lg font-semibold">Lyginamos prekės</h2>
            <?= ikonosMygtukas('uzdaryti', 'Uždaryti palyginimą', ['href' => nuoroda(['dalis' => null])], 'begarsis') ?>
        </div>
        <div class="overflow-x-auto">
            <table class="<?= LENTELE ?>">
                <?= lentelesGalva(['Pavadinimas', 'Tiekėjas', 'Gamintojas', 'Modelis', 'Pristatymas' => 'right', 'Kaina' => 'right', 'Sandėlyje' => 'right', 'Veiksmai' => 'paslepta']) ?>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($visos as $i => $d): ?>
                        <tr class="<?= $i === 0 ? 'bg-primary-50' : LENTELES_EILUTE ?>">
                            <td class="px-4 py-3 font-medium">
                                <?= htmlspecialchars($d['pavadinimas']) ?>
                                <?php if ($i === 0): ?><span class="ml-1"><?= zenkliukas('pasirinkta', 'primary') ?></span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3"><?= nuorodaTekstu($d['tiekejas'], 'tiekejai.php?id=' . (int)$d['tiekejo_id']) ?></td>
                            <td class="px-4 py-3"><?= htmlspecialchars($d['gamintojas'] ?? '—') ?></td>
                            <td class="px-4 py-3"><?= htmlspecialchars($d['modelis'] ?? '—') ?></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right"><?= htmlspecialchars($d['pristatymas']) ?></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right <?= (float)$d['kaina'] == (float)$pigiausia && count($visos) > 1 ? 'font-semibold text-green-700' : '' ?>">
                                <?= eur($d['kaina']) ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right"><?= likutis($d) ?></td>
                            <td class="px-4 py-3 text-right"><?= krepselioMygtukas($d, $d['tiekejas']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$panasios): ?>
            <p class="border-t border-slate-100 px-4 py-3 text-sm text-slate-500">Kiti tiekėjai panašių dalių nesiūlo.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if (!$dalys): ?>
    <?= tusciaBusena($filtruota ? 'Pagal pasirinktus filtrus dalių nerasta.' : 'Dalių sistemoje kol kas nėra.') ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Pavadinimas', 'Tiekėjas', 'Gamintojas', 'Modelis', 'Pristatymas' => 'right', 'Kaina' => 'right', 'Sandėlyje' => 'right', 'Veiksmai' => 'paslepta']) ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($dalys as $d): ?>
                    <?php $aktyvi = $pasirinkta && (int)$d['prekes_id'] === (int)$pasirinkta['prekes_id']; ?>
                    <tr class="<?= $aktyvi ? 'bg-primary-50' : LENTELES_EILUTE ?>">
                        <td class="px-4 py-3 font-medium text-slate-800"><?= htmlspecialchars($d['pavadinimas']) ?></td>
                        <td class="px-4 py-3"><?= nuorodaTekstu($d['tiekejas'], 'tiekejai.php?id=' . (int)$d['tiekejo_id']) ?></td>
                        <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($d['gamintojas'] ?? '—') ?></td>
                        <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($d['modelis'] ?? '—') ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600"><?= htmlspecialchars($d['pristatymas']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-medium"><?= eur($d['kaina']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right"><?= likutis($d) ?></td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-2">
                                <?= ikonosMygtukas('svarstykles', 'Palyginti „' . $d['pavadinimas'] . '“ su kitų tiekėjų dalimis',
                                    ['href' => nuoroda(['dalis' => (int)$d['prekes_id']])], $aktyvi ? 'aktyvus' : 'numatytas') ?>
                                <?= krepselioMygtukas($d, $d['tiekejas']) ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
