<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Direktorius');

$manoId = (int)$_SESSION['naudotojo_id'];

// Galimos rolės imamos iš DB ENUM, tad pridėjus naują (pvz. 'Naudotojas') kodo keisti nereikės
$enum  = $pdo->query("SHOW COLUMNS FROM naudotojas LIKE 'tipas'")->fetch()['Type'];
preg_match_all("/'([^']+)'/", $enum, $m);
$roles = $m[1];

$roliuPav = ['Naudotojas' => 'Naudotojas', 'Vadybininkas' => 'Vadybininkas', 'Tiekejas' => 'Tiekėjas', 'Direktorius' => 'Direktorius'];
$roliuSpalva = ['Naudotojas' => 'pilka', 'Vadybininkas' => 'primary', 'Tiekejas' => 'geltona', 'Direktorius' => 'violetine'];
$rolesPav = fn(?string $r) => $roliuPav[$r] ?? ($r ?? '—');

$q       = trim($_GET['q'] ?? '');
$filtras = in_array($_GET['role'] ?? '', $roles, true) ? $_GET['role'] : '';

// --- «extend» Pakeisti naudotojo teisę ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kam   = (int)($_POST['naudotojo_id'] ?? 0);
    $nauja = $_POST['tipas'] ?? '';

    if ($kam === $manoId) {
        grizti('klaida', 'Savo prieigos pakeisti negalite.');
    }
    if (!in_array($nauja, $roles, true)) {
        grizti('klaida', 'Neteisinga prieiga.');
    }

    $stmt = $pdo->prepare('SELECT vardas, pavarde, tipas FROM naudotojas WHERE naudotojo_id = ?');
    $stmt->execute([$kam]);
    $n = $stmt->fetch();
    if (!$n) {
        grizti('klaida', 'Naudotojas nerastas.');
    }
    if ($n['tipas'] === $nauja) {
        grizti('klaida', 'Naudotojas jau turi šią prieigą.');
    }

    $pdo->prepare('UPDATE naudotojas SET tipas = ? WHERE naudotojo_id = ?')->execute([$nauja, $kam]);
    grizti('sekme', "{$n['vardas']} {$n['pavarde']}: prieiga pakeista iš „{$rolesPav($n['tipas'])}“ į „{$rolesPav($nauja)}“.");
}

// --- Peržiūrėti naudotojus ---
$sql = 'SELECT naudotojo_id, vardas, pavarde, pavadinimas, pastas, telefonas, tipas FROM naudotojas WHERE 1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (CONCAT(vardas, " ", pavarde) LIKE ? OR pavadinimas LIKE ? OR pastas LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
if ($filtras) {
    $sql .= ' AND tipas = ?';
    $params[] = $filtras;
}
$sql .= ' ORDER BY pavarde, vardas';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$naudotojai = $stmt->fetchAll();

$kiekPagalRole = $pdo->query('SELECT tipas, COUNT(*) FROM naudotojas GROUP BY tipas')->fetchAll(PDO::FETCH_KEY_PAIR);

function nuoroda(array $keisti): string {
    $p = array_merge(['q' => $_GET['q'] ?? null, 'role' => $_GET['role'] ?? null], $keisti);
    return '?' . http_build_query(array_filter($p, fn($v) => $v !== null && $v !== ''));
}

$puslapioPavadinimas = 'Naudotojai';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Naudotojai</h1>

<?= paieska($q, 'Ieškoti pagal vardą, įmonę ar el. paštą…', ['role' => $filtras]) ?>

<nav class="mb-6 flex flex-wrap gap-2">
    <?= filtras('Visi', array_sum($kiekPagalRole), nuoroda(['role' => null]), $filtras === '') ?>
    <?php foreach ($roles as $r): ?>
        <?= filtras($rolesPav($r), (int)($kiekPagalRole[$r] ?? 0), nuoroda(['role' => $r]), $filtras === $r) ?>
    <?php endforeach; ?>
</nav>

<?php if (!$naudotojai): ?>
    <?= tusciaBusena('Naudotojų nerasta.') ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Vardas, pavardė', 'Įmonė', 'El. paštas', 'Telefonas', 'Prieiga', 'Keisti prieigą' => 'paslepta']) ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($naudotojai as $n): ?>
                    <?php $nid = (int)$n['naudotojo_id']; $asPats = $nid === $manoId; $vardas = $n['vardas'] . ' ' . $n['pavarde']; ?>
                    <tr class="<?= LENTELES_EILUTE ?>">
                        <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-800">
                            <?= htmlspecialchars($vardas) ?>
                            <?php if ($asPats): ?><span class="ml-1 text-xs font-normal text-slate-400">(jūs)</span><?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($n['pavadinimas'] ?? '—') ?></td>
                        <td class="px-4 py-3"><?= nuorodaTekstu($n['pastas'], 'mailto:' . $n['pastas']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= htmlspecialchars($n['telefonas'] ?? '—') ?></td>
                        <td class="px-4 py-3"><?= zenkliukas($rolesPav($n['tipas']), $roliuSpalva[$n['tipas']] ?? 'pilka') ?></td>
                        <td class="px-4 py-3 text-right">
                            <?= ikonosMygtukas('redaguoti', "Keisti $vardas prieigą",
                                $asPats ? ['disabled' => true] : ['data-atidaryti' => "role-$nid"]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- «extend» Pakeisti naudotojo prieigą – popup langai -->
    <?php foreach ($naudotojai as $n): ?>
        <?php $nid = (int)$n['naudotojo_id']; if ($nid === $manoId) continue; ?>
        <?= dialogoPradzia("role-$nid", $n['vardas'] . ' ' . $n['pavarde'], [
            'plotis' => 'max-w-md',
            'po'     => '<p class="text-sm text-slate-500">' . htmlspecialchars($n['pastas']) . '</p>',
        ]) ?>
            <form method="post" action="<?= htmlspecialchars(nuoroda([])) ?>"
                  onsubmit="return confirm('Pakeisti naudotojo prieigą į „' + this.tipas.options[this.tipas.selectedIndex].text + '“?');">
                <input type="hidden" name="naudotojo_id" value="<?= $nid ?>">
                <div class="px-6 py-5">
                    <?= pasirinkimas('tipas', 'Prieiga', array_combine($roles, array_map($rolesPav, $roles)), $n['tipas'], ['id' => "tipas-$nid"]) ?>
                </div>
                <?= veiksmuJuosta(mygtukas('Atšaukti', 'tekstinis', ['type' => 'button', 'data-uzdaryti' => true]) . mygtukas('Išsaugoti')) ?>
            </form>
        <?= dialogoPabaiga() ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
