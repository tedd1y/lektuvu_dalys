<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Vadybininkas');

$q       = trim($_GET['q'] ?? '');
$dalisId = (int)($_GET['dalis'] ?? 0);

// raktas => [tekstas sąraše, ORDER BY]
$rikiavimai = [
    'kaina'        => ['Kaina: nuo mažiausios',     'p.kaina ASC, p.pavadinimas ASC'],
    'kaina_desc'   => ['Kaina: nuo didžiausios',    'p.kaina DESC, p.pavadinimas ASC'],
    'pavadinimas'  => ['Pavadinimas: A–Z',          'p.pavadinimas ASC, p.kaina ASC'],
    'pavadinimas_desc' => ['Pavadinimas: Z–A',      'p.pavadinimas DESC, p.kaina ASC'],
    'pristatymas'  => ['Greičiausias pristatymas',  'p.pristatymo_laikas IS NULL, p.pristatymo_laikas ASC, p.kaina ASC'],
    'gamintojas'   => ['Gamintojas: A–Z',           'p.gamintojas IS NULL, p.gamintojas ASC, p.kaina ASC'],
    'modelis'      => ['Modelis: A–Z',              'p.modelis IS NULL, p.modelis ASC, p.kaina ASC'],
];
$rik = array_key_exists($_GET['rik'] ?? '', $rikiavimai) ? $_GET['rik'] : 'kaina';
$orderBy = $rikiavimai[$rik][1];

$laukai = 'p.prekes_id, p.pavadinimas, p.gamintojas, p.modelis, p.kaina, p.kiekis, p.pristatymo_laikas, p.tiekejo_id,
           COALESCE(n.pavadinimas, CONCAT(n.vardas, " ", n.pavarde)) AS tiekejas';

function likeReiksme(string $s): string {
    return '%' . addcslashes($s, '%_\\') . '%';
}

// --- Paieška arba atsitiktinės dalys ---
if ($q !== '') {
    $stmt = $pdo->prepare(
        "SELECT $laukai
         FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
         WHERE p.pavadinimas LIKE :q1 OR p.gamintojas LIKE :q2 OR p.modelis LIKE :q3
         ORDER BY $orderBy"
    );
    $like = likeReiksme($q);
    $stmt->execute(['q1' => $like, 'q2' => $like, 'q3' => $like]);
    $dalys = $stmt->fetchAll();
} else {
    // Be paieškos – visos dalys
    $dalys = $pdo->query(
        "SELECT $laukai
         FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
         ORDER BY $orderBy"
    )->fetchAll();
}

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
    $p = array_merge(['q' => $_GET['q'] ?? null, 'rik' => $_GET['rik'] ?? null, 'dalis' => $_GET['dalis'] ?? null], $keisti);
    return '?' . http_build_query(array_filter($p, fn($v) => $v !== null && $v !== ''));
}
function pristatymas(array $d): string {
    return pristatymoLaikas($d['pristatymo_laikas']);
}

$puslapioPavadinimas = 'Dalių paieška';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Dalių paieška</h1>

<?php
// Rikiavimas keičiamas iškart; paslėptas „dalis“ palieka palyginimą atidarytą
$rikiavimas = pasirinkimas('rik', 'Rikiuoti', array_map(fn($r) => $r[0], $rikiavimai), $rik,
    ['be_etiketes' => true, 'onchange' => 'this.form.submit()', 'class' => 'sm:w-56']);
?>
<?= paieska($q, 'Įveskite dalies pavadinimą, gamintoją ar modelį…', ['dalis' => $pasirinkta['prekes_id'] ?? null], $rikiavimas) ?>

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
                            <td class="whitespace-nowrap px-4 py-3 text-right"><?= pristatymas($d) ?></td>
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

<!-- Rezultatai -->
<h2 class="mb-3 text-lg font-semibold">
    <?= $q !== '' ? 'Rasta dalių: ' . count($dalys) : 'Visos dalys' ?>
</h2>

<?php if (!$dalys): ?>
    <?= tusciaBusena($q !== '' ? 'Pagal „' . htmlspecialchars($q) . '“ nieko nerasta.' : 'Dalių sistemoje kol kas nėra.') ?>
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
                        <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600"><?= pristatymas($d) ?></td>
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
