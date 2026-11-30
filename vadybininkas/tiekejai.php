<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Vadybininkas');

$q = trim($_GET['q'] ?? '');

// Tiekėjai su jų prekių skaičiumi (jei įvesta – filtruojam pagal pavadinimą)
$sql = "SELECT n.naudotojo_id, n.vardas, n.pavarde, n.pavadinimas, n.pastas, n.telefonas,
               COUNT(p.prekes_id) AS prekiu_sk
        FROM naudotojas n
        LEFT JOIN preke p ON p.tiekejo_id = n.naudotojo_id
        WHERE n.tipas = 'Tiekejas'";
$params = [];
if ($q !== '') {
    // Įmonės pavadinimas, o jei jo nėra – vardas ir pavardė
    $sql .= " AND (n.pavadinimas LIKE ? OR CONCAT(n.vardas, ' ', n.pavarde) LIKE ?)";
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params = [$like, $like];
}
$sql .= ' GROUP BY n.naudotojo_id ORDER BY COALESCE(n.pavadinimas, n.pavarde)';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tiekejai = $stmt->fetchAll();

// «extend» Peržiūrėti tiekėjo siūlomas dalis – visų tiekėjų dalys viena užklausa,
// kad popup atsidarytų iškart, be puslapio perkrovimo
$dalysPagalTiekeja = [];
foreach ($pdo->query(
    "SELECT p.prekes_id, p.tiekejo_id, p.pavadinimas, p.gamintojas, p.modelis, p.kaina, p.kiekis, p.pristatymo_laikas
     FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
     WHERE n.tipas = 'Tiekejas'
     ORDER BY p.pavadinimas"
) as $p) {
    $dalysPagalTiekeja[$p['tiekejo_id']][] = $p;
}

// ?id=.. (pvz. nuoroda iš dalių paieškos) – to tiekėjo popup atidaromas automatiškai
$atidarytiId = (int)($_GET['id'] ?? 0);
$ids = array_map('intval', array_column($tiekejai, 'naudotojo_id'));
$nerastas = $atidarytiId && !in_array($atidarytiId, $ids, true);

function tiekejoPavadinimas(array $t): string {
    return $t['pavadinimas'] ?: $t['vardas'] . ' ' . $t['pavarde'];
}

$puslapioPavadinimas = 'Tiekėjai';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Tiekėjai</h1>

<?= paieska($q, 'Ieškoti tiekėjo pagal pavadinimą…', [], '',
    $q !== '' ? mygtukas('Rodyti visus', 'tekstinis', ['href' => 'tiekejai.php']) : '') ?>

<?php if ($nerastas): ?>
    <?= pranesimas('Toks tiekėjas nerastas.', 'klaida') ?>
<?php endif; ?>

<?php if (!$tiekejai): ?>
    <?= tusciaBusena($q !== '' ? 'Pagal „' . htmlspecialchars($q) . '“ tiekėjų nerasta.' : 'Tiekėjų kol kas nėra.') ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Tiekėjas', 'El. paštas', 'Telefonas', 'Siūlomų dalių' => 'center', 'Dalys' => 'paslepta']) ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($tiekejai as $t): ?>
                    <?php $id = (int)$t['naudotojo_id']; ?>
                    <tr class="<?= LENTELES_EILUTE ?>">
                        <td class="px-4 py-3">
                            <div class="font-medium text-slate-800"><?= htmlspecialchars(tiekejoPavadinimas($t)) ?></div>
                            <?php if ($t['pavadinimas']): ?>
                                <div class="text-xs text-slate-500"><?= htmlspecialchars($t['vardas'] . ' ' . $t['pavarde']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3"><?= nuorodaTekstu($t['pastas'], 'mailto:' . $t['pastas']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= htmlspecialchars($t['telefonas'] ?? '—') ?></td>
                        <td class="px-4 py-3 text-center tabular-nums"><?= (int)$t['prekiu_sk'] ?></td>
                        <td class="px-4 py-3 text-right">
                            <?= ikonosMygtukas('dalys', 'Peržiūrėti ' . tiekejoPavadinimas($t) . ' siūlomas dalis', ['data-atidaryti' => "tiekejas-$id"]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Popup langai su tiekėjų dalimis -->
    <?php foreach ($tiekejai as $t): ?>
        <?php $id = (int)$t['naudotojo_id']; $prekes = $dalysPagalTiekeja[$id] ?? []; ?>
        <?= dialogoPradzia("tiekejas-$id", tiekejoPavadinimas($t), ['plotis' => 'max-w-5xl', 'atidarytiIskart' => $id === $atidarytiId]) ?>
            <?php if (!$prekes): ?>
                <p class="px-6 py-10 text-center text-slate-500">Šis tiekėjas dalių kol kas nesiūlo.</p>
            <?php else: ?>
                <div class="max-h-[70vh] overflow-auto">
                    <table class="<?= LENTELE ?>">
                        <?= lentelesGalva(['Pavadinimas', 'Gamintojas', 'Modelis', 'Pristatymas' => 'right', 'Kaina' => 'right', 'Sandėlyje' => 'right', 'Veiksmai' => 'paslepta'], 'sticky top-0') ?>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($prekes as $p): ?>
                                <tr class="<?= LENTELES_EILUTE ?>">
                                    <td class="px-4 py-3 font-medium"><?= htmlspecialchars($p['pavadinimas']) ?></td>
                                    <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($p['gamintojas'] ?? '—') ?></td>
                                    <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($p['modelis'] ?? '—') ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600"><?= pristatymoLaikas($p['pristatymo_laikas']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right"><?= eur($p['kaina']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right"><?= likutis($p) ?></td>
                                    <td class="px-4 py-3 text-right"><?= krepselioMygtukas($p, tiekejoPavadinimas($t)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?= dialogoPabaiga() ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
