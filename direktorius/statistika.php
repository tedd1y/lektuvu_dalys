<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Direktorius');

// Kiek kokių detalių užsakyta, už kokią sumą ir kada bus pristatytos.
// Atšaukti užsakymai neįskaičiuojami.
// Pristatymo data – užsakyme išsaugota data (pateikimas + ilgiausias dalies pristatymo laikas darbo dienomis).
// Rodoma vėliausia dar nepristatytų (Pateiktas / Priimtas) užsakymų data.
$dalys = $pdo->query(
    "SELECT p.prekes_id, p.pavadinimas, p.gamintojas, p.modelis, p.pristatymo_laikas,
            COALESCE(t.pavadinimas, CONCAT(t.vardas, ' ', t.pavarde)) AS tiekejas,
            SUM(up.kiekis) AS kiekis,
            SUM(up.suma)   AS suma,
            SUM(u.busena IN ('Pateiktas', 'Priimtas')) AS laukiama,
            MAX(CASE WHEN u.busena IN ('Pateiktas', 'Priimtas') THEN u.pristatymo_data END) AS pristatymo_data
     FROM uzsakymo_preke up
     JOIN uzsakymas u  ON u.uzsakymo_id = up.uzsakymo_id
     JOIN preke p      ON p.prekes_id = up.prekes_id
     JOIN naudotojas t ON t.naudotojo_id = p.tiekejo_id
     WHERE u.busena <> 'Atsauktas'
     GROUP BY p.prekes_id
     ORDER BY kiekis DESC, suma DESC"
)->fetchAll();

$visoKiekis = array_sum(array_column($dalys, 'kiekis'));
$visoSuma   = array_sum(array_column($dalys, 'suma'));

$puslapioPavadinimas = 'Statistika';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Užsakymų statistika</h1>

<?php if (!$dalys): ?>
    <?= tusciaBusena('Užsakymų kol kas nėra.') ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Detalė', 'Tiekėjas', 'Užsakyta' => 'right', 'Suma' => 'right', 'Bus pristatyta' => 'right']) ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($dalys as $d): ?>
                    <tr class="<?= LENTELES_EILUTE ?>">
                        <td class="px-4 py-3">
                            <div class="font-medium text-slate-800"><?= htmlspecialchars($d['pavadinimas']) ?></div>
                            <div class="text-xs text-slate-500"><?= htmlspecialchars($d['gamintojas'] ?? '—') ?> · <?= htmlspecialchars($d['modelis'] ?? '—') ?></div>
                        </td>
                        <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($d['tiekejas']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums"><?= (int)$d['kiekis'] ?> vnt.</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums"><?= eur($d['suma']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <?php if ((int)$d['laukiama'] === 0): ?>
                                <span class="text-green-700">Pristatyta</span>
                            <?php elseif ($d['pristatymo_data']): ?>
                                <span class="tabular-nums"><?= htmlspecialchars($d['pristatymo_data']) ?></span>
                            <?php else: ?>
                                <span class="text-slate-400">Nenurodyta</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="border-t-2 border-slate-200 bg-slate-50">
                <tr>
                    <td colspan="2" class="px-4 py-3 font-semibold">Iš viso</td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums"><?= (int)$visoKiekis ?> vnt.</td>
                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums"><?= eur($visoSuma) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
