<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/funkcijos.php';

tikrintiRole('Tiekejas');

$laukai  = DALIES_LAUKAI;
$klaidos = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$laukai, $klaidos, $kaina] = tikrintiDali($pdo, $_POST, (int)$_SESSION['naudotojo_id']);

    if (!$klaidos) {
        $stmt = $pdo->prepare(
            'INSERT INTO preke (tiekejo_id, pavadinimas, kategorija, gamintojas, modelis, kaina, kiekis, pristatymas)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $_SESSION['naudotojo_id'],
            $laukai['pavadinimas'],
            $laukai['kategorija'],
            arbaNull($laukai['gamintojas']),
            arbaNull($laukai['modelis']),
            $kaina,
            (int)$laukai['kiekis'],
            $laukai['pristatymas'],
        ]);

        $_SESSION['zinute'] = ['tipas' => 'sekme', 'tekstas' => '„' . $laukai['pavadinimas'] . '“ pridėta prie jūsų siūlomų dalių.'];
        header('Location: prideti_dalis.php');
        exit;
    }
}

$l = fn(string $name, string $etikete, array $p = []) =>
    laukas($name, $etikete, $laukai[$name], ['klaida' => $klaidos[$name] ?? null] + $p);

$puslapioPavadinimas = 'Pridėti dalį';
require __DIR__ . '/../includes/header.php';
?>

<div class="max-w-2xl">
    <h1 class="mb-6 text-2xl font-semibold">Pridėti siūlomą dalį</h1>

    <form method="post" novalidate class="border border-slate-200 bg-white">
        <div class="space-y-5 p-6">
            <?= $l('pavadinimas', 'Pavadinimas', ['required' => true, 'maxlength' => 100, 'placeholder' => 'pvz. Hidraulinis siurblys']) ?>

            <div class="grid gap-5 sm:grid-cols-2">
                <?= $l('gamintojas', 'Gamintojas', ['maxlength' => 100, 'placeholder' => 'pvz. Parker']) ?>
                <?= $l('modelis', 'Modelis', ['maxlength' => 100, 'placeholder' => 'pvz. PV-200']) ?>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <?= $l('kaina', 'Kaina', ['required' => true, 'inputmode' => 'decimal', 'placeholder' => '0,00', 'priedas' => '€']) ?>
                <?= $l('kiekis', 'Kiekis sandėlyje', ['required' => true, 'type' => 'number', 'inputmode' => 'numeric', 'placeholder' => '0', 'priedas' => 'vnt.']) ?>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <?= $l('kategorija', 'Kategorija', ['required' => true, 'maxlength' => 100, 'placeholder' => 'pvz. Hidraulika', 'list' => 'kategorijos']) ?>
                <?= pasirinkimas('pristatymas', 'Pristatymo laikas', ['' => 'Pasirinkite…'] + pristatymoParinktys($pdo), $laukai['pristatymas'],
                    ['required' => true, 'klaida' => $klaidos['pristatymas'] ?? null]) ?>
                <?= pasiulymai('kategorijos', kategorijos($pdo)) ?>
            </div>
        </div>

        <?= veiksmuJuosta(mygtukas('Atšaukti', 'tekstinis', ['href' => $base . '/index.php']) . mygtukas('Pridėti dalį')) ?>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
