<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Vadybininkas');

// Filtrai: pavadinimas, tiekėjas, kategorija, gamintojas, modelis, pristatymas
$q          = trim($_GET['q'] ?? '');
$tiekejoId  = (int)($_GET['tiekejas'] ?? 0);
$kategorija = trim($_GET['kategorija'] ?? '');
$gamintojas = trim($_GET['gamintojas'] ?? '');
$modelis    = trim($_GET['modelis'] ?? '');
$pristatymoParinktys = pristatymoParinktys($pdo);
$pristatymas = isset($pristatymoParinktys[$_GET['pristatymas'] ?? '']) ? $_GET['pristatymas'] : '';
$filtruota  = $q !== '' || $tiekejoId || $kategorija !== '' || $gamintojas !== '' || $modelis !== '' || $pristatymas !== '';
$dalisId = (int)($_GET['dalis'] ?? 0);

// raktas => [tekstas sąraše, ORDER BY]
$rikiavimai = [
    'kaina'        => ['Kaina ↑',     'p.kaina ASC, p.pavadinimas ASC'],
    'kaina_desc'   => ['Kaina ↓',    'p.kaina DESC, p.pavadinimas ASC'],
    'pavadinimas'  => ['Pavadinimas A–Z',          'p.pavadinimas ASC, p.kaina ASC'],
    'pavadinimas_desc' => ['Pavadinimas Z–A',      'p.pavadinimas DESC, p.kaina ASC'],
    'pristatymas'  => ['Pristatymas ↑',  'p.pristatymas ASC, p.kaina ASC'],   // ENUM rikiuojamas pagal eilės tvarką
    'gamintojas'   => ['Gamintojas A–Z',           'p.gamintojas IS NULL, p.gamintojas ASC, p.kaina ASC'],
    'modelis'      => ['Modelis A–Z',              'p.modelis IS NULL, p.modelis ASC, p.kaina ASC'],
];
$rik = array_key_exists($_GET['rik'] ?? '', $rikiavimai) ? $_GET['rik'] : 'kaina';
$orderBy = $rikiavimai[$rik][1];

$laukai = 'p.prekes_id, p.pavadinimas, p.kategorija, p.gamintojas, p.modelis, p.kaina, p.kiekis, p.pristatymas, p.tiekejo_id,
           COALESCE(n.pavadinimas, CONCAT(n.vardas, " ", n.pavarde)) AS tiekejas';

function likeReiksme(string $s): string {
    return '%' . addcslashes($s, '%_\\') . '%';
}

// --- Paieška pagal filtrus (be filtrų – visos dalys) ---
$salygos = ['1'];
$params  = [];
if ($q !== '')          { $salygos[] = 'p.pavadinimas LIKE ?'; $params[] = likeReiksme($q); }
if ($tiekejoId)         { $salygos[] = 'p.tiekejo_id = ?';     $params[] = $tiekejoId; }
if ($kategorija !== '') { $salygos[] = 'p.kategorija LIKE ?';  $params[] = likeReiksme($kategorija); }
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
    // Panašios = kitos dalys (bet kurio tiekėjo, ir to paties) su TUO PAČIU modeliu. Kategorija tik atmeta:
    //   abi kategorijos užpildytos ir skiriasi → nerodom;
    //   sutampa arba bent viena tuščia        → rodom (pirma – tos pačios kategorijos).
    // Pasirinkta dalis be modelio panašių neturi.
    $lygModelis    = trim((string)$pasirinkta['modelis']);
    $lygKategorija = trim((string)$pasirinkta['kategorija']);

    if ($lygModelis !== '') {
        $stmt = $pdo->prepare(
            "SELECT $laukai
             FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
             WHERE p.prekes_id <> :dalis
               AND p.modelis = :modelis
               AND (:kategorija1 = '' OR TRIM(p.kategorija) = '' OR p.kategorija = :kategorija2)
             ORDER BY (:kategorija3 <> '' AND p.kategorija = :kategorija4) DESC, $orderBy
             LIMIT 20"
        );
        $stmt->execute([
            'dalis'       => $pasirinkta['prekes_id'],
            'modelis'     => $lygModelis,
            'kategorija1' => $lygKategorija, 'kategorija2' => $lygKategorija,
            'kategorija3' => $lygKategorija, 'kategorija4' => $lygKategorija,
        ]);
        $panasios = $stmt->fetchAll();
    }
}

// Pagalbinės funkcijos
function nuoroda(array $keisti): string {
    $esami = array_intersect_key($_GET, array_flip(['q', 'tiekejas', 'kategorija', 'gamintojas', 'modelis', 'pristatymas', 'rik', 'dalis']));
    $p = array_merge($esami, $keisti);
    return '?' . http_build_query(array_filter($p, fn($v) => $v !== null && $v !== ''));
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
    <?= pasirinkimas('rik', 'Rikiuoti', array_map(fn($r) => $r[0], $rikiavimai), $rik,
        ['be_etiketes' => true, 'onchange' => 'this.form.submit()']) ?>
    <?= pasiulymai('kategorijos', kategorijos($pdo)) ?>
</form>

<?php if ($dalisId && !$pasirinkta): ?>
    <?= pranesimas('Tokia dalis nerasta.', 'klaida') ?>
<?php endif; ?>

<!-- Palyginimas: pasirinkta prekė, po ja – panašių prekių lentelė -->
<?php if ($pasirinkta): ?>
    <?php
    $pigiausia = min(array_column(array_merge([$pasirinkta], $panasios), 'kaina'));

    // Viena prekės eilutė (naudojama abiejose lentelėse)
    $eilute = function (array $d, string $klase = '') use ($pigiausia, $panasios): string {
        $pigi = (float)$d['kaina'] == (float)$pigiausia && $panasios;
        return '<tr class="' . ($klase ?: LENTELES_EILUTE) . '">'
            . '<td class="px-4 py-3 font-medium">' . htmlspecialchars($d['pavadinimas']) . '</td>'
            . '<td class="px-4 py-3 text-slate-600">' . htmlspecialchars($d['kategorija'] !== '' ? $d['kategorija'] : '—') . '</td>'
            . '<td class="px-4 py-3">' . nuorodaTekstu($d['tiekejas'], 'tiekejai.php?id=' . (int)$d['tiekejo_id']) . '</td>'
            . '<td class="px-4 py-3">' . htmlspecialchars($d['gamintojas'] ?? '—') . '</td>'
            . '<td class="px-4 py-3">' . htmlspecialchars($d['modelis'] ?? '—') . '</td>'
            . '<td class="whitespace-nowrap px-4 py-3 text-right">' . htmlspecialchars($d['pristatymas']) . '</td>'
            . '<td class="whitespace-nowrap px-4 py-3 text-right ' . ($pigi ? 'font-semibold text-green-700' : '') . '">' . eur($d['kaina']) . '</td>'
            . '<td class="whitespace-nowrap px-4 py-3 text-right">' . likutis($d) . '</td>'
            . '<td class="px-4 py-3 text-right">' . krepselioMygtukas($d, $d['tiekejas']) . '</td>'
            . '</tr>';
    };
    ?>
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
<?php endif; ?>

<!-- Visų dalių sąrašas – tik kai neatidarytas palyginimas -->
<?php if ($pasirinkta): ?>
<?php elseif (!$dalys): ?>
    <?= tusciaBusena($filtruota ? 'Pagal pasirinktus filtrus dalių nerasta.' : 'Dalių sistemoje kol kas nėra.') ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= DALIU_LENTELE ?>">
            <?= $galva ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($dalys as $d): ?>
                    <?php $aktyvi = $pasirinkta && (int)$d['prekes_id'] === (int)$pasirinkta['prekes_id']; ?>
                    <tr class="<?= $aktyvi ? 'bg-primary-50' : LENTELES_EILUTE ?>">
                        <td class="px-4 py-3 font-medium text-slate-800"><?= htmlspecialchars($d['pavadinimas']) ?></td>
                        <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($d['kategorija'] !== '' ? $d['kategorija'] : '—') ?></td>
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
