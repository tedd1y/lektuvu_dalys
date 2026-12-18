<?php
require __DIR__ . '/../includes/bootstrap.php';

tikrintiRole('Vadybininkas');

$q = trim($_GET['q'] ?? '');

$tiekejai = tiekejuSarasas($pdo, $q);

// «extend» Peržiūrėti tiekėjo siūlomas dalis – visų tiekėjų dalys viena užklausa,
// kad popup atsidarytų iškart, be puslapio perkrovimo
$dalysPagalTiekeja = dalysPagalTiekeja($pdo);

// ?id=.. (pvz. nuoroda iš dalių paieškos) – to tiekėjo popup atidaromas automatiškai
$atidarytiId = (int)($_GET['id'] ?? 0);
$nerastas = $atidarytiId && !in_array($atidarytiId, array_map('intval', array_column($tiekejai, 'naudotojo_id')), true);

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
                            <div class="font-medium text-slate-800"><?= htmlspecialchars($t['rodomas']) ?></div>
                            <?php if ($t['pavadinimas']): ?>
                                <div class="text-xs text-slate-500"><?= htmlspecialchars($t['vardas'] . ' ' . $t['pavarde']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3"><?= nuorodaTekstu($t['pastas'], 'mailto:' . $t['pastas']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= htmlspecialchars($t['telefonas'] ?? '—') ?></td>
                        <td class="px-4 py-3 text-center tabular-nums"><?= (int)$t['prekiu_sk'] ?></td>
                        <td class="px-4 py-3 text-right">
                            <?= ikonosMygtukas('dalys', 'Peržiūrėti ' . $t['rodomas'] . ' siūlomas dalis', ['data-atidaryti' => "tiekejas-$id"]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Popup langai su tiekėjų dalimis -->
    <?php foreach ($tiekejai as $t): ?>
        <?php $id = (int)$t['naudotojo_id']; $prekes = $dalysPagalTiekeja[$id] ?? []; ?>
        <?= dialogoPradzia("tiekejas-$id", $t['rodomas'], ['plotis' => 'max-w-5xl', 'atidarytiIskart' => $id === $atidarytiId]) ?>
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
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600"><?= htmlspecialchars($p['pristatymas']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right"><?= eur($p['kaina']) ?></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right"><?= likutis($p) ?></td>
                                    <td class="px-4 py-3 text-right"><?= krepselioMygtukas($p, $t['rodomas']) ?></td>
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
