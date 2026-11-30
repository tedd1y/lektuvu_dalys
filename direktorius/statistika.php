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
    "SELECT p.prekes_id, p.pavadinimas, p.gamintojas, p.modelis,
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

// --- Diagramos ---
// Skritulinė: kiek užsakymų turi dalių su kiekvienu pristatymo intervalu (visi ENUM intervalai, net ir su 0).
// Užsakymas su skirtingų intervalų dalimis įskaičiuojamas į kiekvieną iš jų.
$pagalPristatyma = array_fill_keys(enumReiksmes($pdo, 'preke', 'pristatymas'), 0);
foreach ($pdo->query(
    "SELECT p.pristatymas, COUNT(DISTINCT u.uzsakymo_id) AS kiek
     FROM uzsakymo_preke up
     JOIN uzsakymas u ON u.uzsakymo_id = up.uzsakymo_id
     JOIN preke p     ON p.prekes_id = up.prekes_id
     WHERE u.busena <> 'Atsauktas'
     GROUP BY p.pristatymas"
) as $r) {
    $pagalPristatyma[$r['pristatymas']] = (int)$r['kiek'];
}

// Stulpelinė: kiek išleista kiekvienai nupirktai prekei (didžiausios viršuje)
$pagalSuma = $dalys;
usort($pagalSuma, fn($a, $b) => $b['suma'] <=> $a['suma']);

$diagramos = [
    'bar' => [
        'etiketes' => array_map(fn($d) => $d['pavadinimas'], $pagalSuma),
        'tiekejai' => array_map(fn($d) => $d['tiekejas'], $pagalSuma),
        'reiksmes' => array_map(fn($d) => round((float)$d['suma'], 2), $pagalSuma),
    ],
    'pie' => [
        'etiketes' => array_keys($pagalPristatyma),
        'reiksmes' => array_values($pagalPristatyma),
    ],
];

$puslapioPavadinimas = 'Statistika';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Užsakymų statistika</h1>

<?php if (!$dalys): ?>
    <?= tusciaBusena('Užsakymų kol kas nėra.') ?>
<?php else: ?>
    <!-- Diagramos: [stulpelinė] [skritulinė] -->
    <div class="mb-6 grid gap-4 lg:grid-cols-2">
        <?= kortele('Nupirktų prekių sumos', '<div class="relative h-72"><canvas id="diagrama-sumos" role="img" aria-label="Stulpelinė diagrama: kiek išleista kiekvienai prekei"></canvas></div>') ?>
        <?= kortele('Užsakymai pagal pristatymo laiką', '<div class="relative h-72"><canvas id="diagrama-pristatymas" role="img" aria-label="Skritulinė diagrama: užsakymų skaičius pagal pristatymo intervalą"></canvas></div>') ?>
    </div>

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

<?php if ($dalys): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
(() => {
    const duom = <?= json_encode($diagramos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    const eur = n => n.toLocaleString('lt-LT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';

    // Projekto spalvos (primary skalė, hex – canvas'ui)
    const PRIMARY = '#df500c', PRIMARY_TAMSI = '#bb3f00';
    // Pristatymo intervalai surikiuoti nuo greičiausio – viena spalva, nuo šviesios iki tamsios
    const SKALE = ['#ffa282', '#f37a4e', '#bb3f00', '#70280a'];
    const TEKSTAS = '#475569', TINKLELIS = '#e2e8f0';

    Chart.defaults.font.family = 'Inter, ui-sans-serif, system-ui, sans-serif';
    Chart.defaults.font.size = 12;
    Chart.defaults.color = TEKSTAS;
    Chart.defaults.plugins.tooltip.cornerRadius = 0;
    Chart.defaults.plugins.tooltip.padding = 10;

    // Stulpelinė (horizontali – ilgi prekių pavadinimai telpa)
    new Chart(document.getElementById('diagrama-sumos'), {
        type: 'bar',
        data: {
            labels: duom.bar.etiketes,
            datasets: [{
                data: duom.bar.reiksmes,
                backgroundColor: PRIMARY,
                hoverBackgroundColor: PRIMARY_TAMSI,
                borderRadius: 0,
                barPercentage: 0.7,
                categoryPercentage: 0.9,
            }],
        },
        options: {
            indexAxis: 'y',
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        title: i => duom.bar.etiketes[i[0].dataIndex],
                        label: i => ' ' + eur(i.raw),
                        afterLabel: i => ' ' + duom.bar.tiekejai[i.dataIndex],
                    },
                },
            },
            scales: {
                x: {
                    beginAtZero: true,
                    grid: { color: TINKLELIS },
                    border: { display: false },
                    ticks: { callback: v => v.toLocaleString('lt-LT') + ' €', maxTicksLimit: 5 },
                },
                y: {
                    grid: { display: false },
                    ticks: { callback: function (v) { const t = this.getLabelForValue(v); return t.length > 22 ? t.slice(0, 21) + '…' : t; } },
                },
            },
        },
    });

    // Skritulinė: užsakymų skaičius pagal pristatymo intervalą
    const visoUzsakymu = duom.pie.reiksmes.reduce((a, b) => a + b, 0);
    new Chart(document.getElementById('diagrama-pristatymas'), {
        type: 'pie',
        data: {
            labels: duom.pie.etiketes,
            datasets: [{
                data: duom.pie.reiksmes,
                backgroundColor: SKALE,
                hoverBackgroundColor: SKALE,
                borderColor: '#ffffff',
                // 2px baltas tarpas tarp segmentų; kai segmentas vienas – be jo (kitaip matosi linija)
                borderWidth: duom.pie.reiksmes.filter(v => v > 0).length > 1 ? 2 : 0,
                hoverOffset: 6,
            }],
        },
        options: {
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right',
                    labels: {
                        boxWidth: 12, boxHeight: 12, padding: 14,
                        // Legenda su kiekiais – identitetas ne vien spalva
                        generateLabels: ch => Chart.overrides.pie.plugins.legend.labels.generateLabels(ch).map(l => ({
                            ...l, text: `${l.text} — ${duom.pie.reiksmes[l.index]}`,
                        })),
                    },
                },
                tooltip: {
                    callbacks: {
                        label: i => {
                            const proc = visoUzsakymu ? Math.round(i.raw / visoUzsakymu * 100) : 0;
                            return ` ${i.raw} užsak. (${proc} %)`;
                        },
                    },
                },
            },
        },
    });
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
