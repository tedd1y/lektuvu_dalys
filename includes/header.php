<?php
// Naudojimas puslapyje:
//   $puslapioPavadinimas = 'Tiekėjai';
//   require __DIR__ . '/../includes/header.php';

require_once __DIR__ . '/komponentai.php';

$base = '/lektuvu_dalys';

$meniu = [
    'Vadybininkas' => [
        'Tiekėjai'        => '/vadybininkas/tiekejai.php',
        'Dalių paieška'   => '/vadybininkas/daliu_paieska.php',
        'Mano užsakymai'  => '/vadybininkas/pateikti_uzsakymai.php',
    ],
    'Tiekejas' => [
        'Mano dalys'      => '/tiekejas/dalys.php',
        'Pridėti dalį'    => '/tiekejas/prideti_dalis.php',
        'Gauti užsakymai' => '/tiekejas/gauti_uzsakymai.php',
    ],
    'Direktorius' => [
        'Naudotojai'      => '/direktorius/naudotojai.php',
        'Statistika'      => '/direktorius/statistika.php',
    ],
];

$roliuPavadinimai = [
    'Naudotojas'   => 'Naudotojas',
    'Vadybininkas' => 'Vadybininkas',
    'Tiekejas'     => 'Tiekėjas',
    'Direktorius'  => 'Direktorius',
];

$tipas       = $_SESSION['tipas'] ?? null;
$dabartinis  = $_SERVER['SCRIPT_NAME'];
$nuorodos    = $meniu[$tipas] ?? [];
$suKrepseliu = $tipas === 'Vadybininkas';

// Vienkartinė žinutė po redirect (pvz. „Užsakymas pateiktas“)
$zinute = $_SESSION['zinute'] ?? null;
unset($_SESSION['zinute']);

require __DIR__ . '/head.php';
?>
<body class="flex min-h-screen flex-col bg-fonas font-sans text-slate-800 antialiased"
      data-naudotojas="<?= (int)($_SESSION['naudotojo_id'] ?? 0) ?>">

<header class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-3">
        <div class="flex flex-wrap items-center gap-6">
            <a href="<?= $base ?>/index.php" class="font-semibold text-primary-700">✈ Lėktuvų dalys</a>

            <nav class="flex flex-wrap gap-1">
                <?php foreach ($nuorodos as $tekstas => $kelias): ?>
                    <?php $aktyvi = $dabartinis === $base . $kelias; ?>
                    <a href="<?= $base . $kelias ?>"
                       class="border-b-2 px-3 py-1.5 text-sm <?= $aktyvi ? 'border-primary font-medium text-primary-800' : 'border-transparent text-slate-600 hover:text-primary-700' ?>">
                        <?= htmlspecialchars($tekstas) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>

        <?php if (isset($_SESSION['naudotojo_id'])): ?>
            <div class="flex items-center gap-4 text-sm">
                <?php if ($suKrepseliu): ?>
                    <?php $krepselyje = $dabartinis === $base . '/vadybininkas/krepselis.php'; ?>
                    <a href="<?= $base ?>/vadybininkas/krepselis.php" aria-label="Krepšelis"
                       class="relative p-2 <?= $krepselyje ? 'bg-primary-50 text-primary-800' : 'text-slate-600 hover:bg-slate-100' ?>">
                        <?= ikona('krepselis', 'h-6 w-6') ?>
                        <span data-krepselio-kiekis
                              class="absolute -right-1 -top-1 hidden h-5 min-w-[1.25rem] bg-primary px-1 text-center text-xs font-semibold leading-5 text-white">0</span>
                    </a>
                <?php endif; ?>
                <span class="flex flex-col items-end leading-tight">
                    <span class="font-medium text-slate-700">
                        <?= htmlspecialchars($_SESSION['vardas'] . ' ' . $_SESSION['pavarde']) ?>
                    </span>
                    <span class="text-xs text-slate-500">
                        <?= htmlspecialchars($roliuPavadinimai[$tipas] ?? $tipas) ?>
                    </span>
                </span>
                <a href="<?= $base ?>/atsijungti.php" class="text-red-600 hover:underline">Atsijungti</a>
            </div>
        <?php endif; ?>
    </div>
</header>

<main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
    <?php if ($zinute): ?>
        <?= pranesimas($zinute['tekstas'], $zinute['tipas'] ?? 'sekme') ?>
    <?php endif; ?>
