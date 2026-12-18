<?php
require __DIR__ . '/includes/bootstrap.php';

// jei prisijunges
if (isset($_SESSION['naudotojo_id'])) {
    header('Location: index.php');
    exit;
}

$laukai  = REGISTRACIJOS_LAUKAI;
$klaidos = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$laukai, $klaidos] = tikrintiRegistracija($pdo, $_POST);

    if (!$klaidos) {
        sukurtiNaudotoja($pdo, $laukai, $_POST['slaptazodis']);
        $_SESSION['zinute'] = ['tipas' => 'sekme', 'tekstas' => 'Registracija sėkminga. Dabar galite prisijungti.'];
        header('Location: prisijungti.php');
        exit;
    }
}

$puslapioPavadinimas = 'Registracija';
require __DIR__ . '/includes/head.php';
?>
<body class="flex min-h-screen items-center justify-center bg-fonas px-4 py-10 font-sans text-slate-800 antialiased">

<div class="w-full max-w-md">
    <h1 class="mb-1 text-center text-2xl font-semibold"><span class="text-primary">✈</span> Lėktuvų dalys</h1>
    <p class="mb-6 text-center text-slate-500">Sukurkite paskyrą</p>

    <div class="border border-slate-200 bg-white p-6">
        <?php if ($klaidos): ?>
            <div class="mb-4 border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                <ul class="list-disc space-y-0.5 pl-4">
                    <?php foreach ($klaidos as $k): ?>
                        <li><?= htmlspecialchars($k) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" class="space-y-4" novalidate>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= laukas('vardas', 'Vardas', $laukai['vardas'], ['required' => true]) ?>
                <?= laukas('pavarde', 'Pavardė', $laukai['pavarde'], ['required' => true]) ?>
            </div>
            <?= laukas('pavadinimas', 'Įmonės pavadinimas', $laukai['pavadinimas']) ?>
            <?= laukas('pastas', 'El. paštas', $laukai['pastas'], ['type' => 'email', 'required' => true]) ?>
            <?= laukas('telefonas', 'Telefonas', $laukai['telefonas'], ['type' => 'tel']) ?>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= laukas('slaptazodis', 'Slaptažodis', '', ['type' => 'password', 'required' => true]) ?>
                <?= laukas('slaptazodis2', 'Pakartokite slaptažodį', '', ['type' => 'password', 'required' => true]) ?>
            </div>
            <?= mygtukas('Registruotis', 'pagrindinis', ['type' => 'submit', 'class' => 'w-full']) ?>
        </form>
    </div>

    <p class="mt-4 text-center text-sm text-slate-600">
        Jau turite paskyrą? <?= nuorodaTekstu('Prisijunkite', 'prisijungti.php') ?>
    </p>
</div>

</body>
</html>
