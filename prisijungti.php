<?php
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/komponentai.php';

// jei prisijunges
if (isset($_SESSION['naudotojo_id'])) {
    header('Location: index.php');
    exit;
}

$klaida = '';
$pastas = '';

// žinutė po registracijos
$zinute = $_SESSION['zinute']['tekstas'] ?? '';
unset($_SESSION['zinute']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pastas      = trim($_POST['pastas'] ?? '');
    $slaptazodis = $_POST['slaptazodis'] ?? '';

    if ($pastas === '' || $slaptazodis === '') {
        $klaida = 'Užpildykite visus laukus.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT naudotojo_id, vardas, pavarde, slaptazodis, tipas
             FROM naudotojas WHERE pastas = ?'
        );
        $stmt->execute([$pastas]);
        $naudotojas = $stmt->fetch();

        if ($naudotojas && password_verify($slaptazodis, $naudotojas['slaptazodis'])) {
            session_regenerate_id(true);
            $_SESSION['naudotojo_id'] = $naudotojas['naudotojo_id'];
            $_SESSION['vardas']       = $naudotojas['vardas'];
            $_SESSION['pavarde']      = $naudotojas['pavarde'];
            $_SESSION['tipas']        = $naudotojas['tipas'];

            header('Location: index.php');
            exit;
        }

        $klaida = 'Neteisingas el. paštas arba slaptažodis.';
    }
}
$puslapioPavadinimas = 'Prisijungimas';
require __DIR__ . '/includes/head.php';
?>
<body class="flex min-h-screen items-center justify-center bg-fonas px-4 font-sans text-slate-800 antialiased">

<div class="w-full max-w-sm">
    <h1 class="mb-1 text-center text-2xl font-semibold"><span class="text-primary">✈</span> Lėktuvų dalys</h1>
    <p class="mb-6 text-center text-slate-500">Prisijunkite prie sistemos</p>

    <div class="border border-slate-200 bg-white p-6">
        <?php if ($zinute !== ''): ?><?= pranesimas($zinute, 'sekme', 'mb-4') ?><?php endif; ?>
        <?php if ($klaida !== ''): ?><?= pranesimas($klaida, 'klaida', 'mb-4') ?><?php endif; ?>

        <form method="post" class="space-y-4" novalidate>
            <?= laukas('pastas', 'El. paštas', $pastas, ['type' => 'email', 'required' => true, 'autofocus' => true]) ?>
            <?= laukas('slaptazodis', 'Slaptažodis', '', ['type' => 'password', 'required' => true]) ?>
            <?= mygtukas('Prisijungti', 'pagrindinis', ['type' => 'submit', 'class' => 'w-full']) ?>
        </form>
    </div>

    <p class="mt-4 text-center text-sm text-slate-600">
        Neturite paskyros? <?= nuorodaTekstu('Registruokitės', 'registracija.php') ?>
    </p>
</div>

</body>
</html>
