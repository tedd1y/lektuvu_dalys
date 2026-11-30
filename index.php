<?php
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';

tikrintiRole(); // bet kuris prisijungęs naudotojas

require __DIR__ . '/includes/meniu.php';

$mano = MENIU[$_SESSION['tipas']] ?? [];

$puslapioPavadinimas = 'Pradžia';
require __DIR__ . '/includes/header.php';
?>

<h1 class="text-2xl font-semibold mb-6">Pasirinkite veiksmą</h1>

<?php if ($mano): ?>
    <ul class="max-w-2xl divide-y divide-slate-200 border border-slate-200 bg-white">
        <?php foreach ($mano as $kelias => [$pavadinimas, $aprasymas]): ?>
            <li>
                <a href="<?= htmlspecialchars($base . $kelias) ?>" class="group flex items-center justify-between gap-4 px-5 py-4 hover:bg-slate-50">
                    <span>
                        <span class="block font-medium text-slate-800 group-hover:text-primary-700"><?= htmlspecialchars($pavadinimas) ?></span>
                        <span class="block text-sm text-slate-500"><?= htmlspecialchars($aprasymas) ?></span>
                    </span>
                    <?= ikona('rodykle', 'h-5 w-5 shrink-0 text-slate-400 group-hover:text-primary') ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
    <?= pranesimas('Jūsų paskyra sukurta, tačiau dar neturi prieigos. Kreipkitės į direktorių, kad jis suteiktų jums prieigą.', 'ispejimas', 'max-w-2xl') ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
