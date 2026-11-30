<?php
require __DIR__ . '/../includes/bootstrap.php';

tikrintiRole('Tiekejas');

$laukai  = DALIES_LAUKAI;
$klaidos = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$laukai, $klaidos, $kaina] = tikrintiDali($pdo, $_POST, (int)$_SESSION['naudotojo_id']);

    if (!$klaidos) {
        issaugotiDali($pdo, $laukai, $kaina, (int)$_SESSION['naudotojo_id']);

        $_SESSION['zinute'] = ['tipas' => 'sekme', 'tekstas' => '„' . $laukai['pavadinimas'] . '“ pridėta prie jūsų siūlomų dalių.'];
        header('Location: prideti_dalis.php');
        exit;
    }
}

$puslapioPavadinimas = 'Pridėti dalį';
require __DIR__ . '/../includes/header.php';
?>

<div class="max-w-2xl">
    <h1 class="mb-6 text-2xl font-semibold">Pridėti siūlomą dalį</h1>

    <form method="post" novalidate class="border border-slate-200 bg-white">
        <div class="space-y-4 p-6">
            <?= dalisLaukai($pdo, $laukai, $klaidos) ?>
            <?= pasiulymai('kategorijos', kategorijos($pdo)) ?>
        </div>

        <?= veiksmuJuosta(mygtukas('Atšaukti', 'tekstinis', ['href' => $base . '/index.php']) . mygtukas('Pridėti dalį')) ?>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
