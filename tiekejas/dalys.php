<?php
require __DIR__ . '/../includes/bootstrap.php';

tikrintiRole('Tiekejas');

$manoId = (int)$_SESSION['naudotojo_id'];
$q      = trim($_GET['q'] ?? '');

$redaguojamaId = 0;     // > 0, kai išsaugant buvo klaidų – tą popup atidarom iš naujo
$laukai  = null;        // tos dalies įvestos reikšmės
$klaidos = [];

// --- Veiksmai ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id    = (int)($_POST['prekes_id'] ?? 0);
    $dalis = tiekejoDalis($pdo, $id, $manoId);
    if (!$dalis) {
        grizti('klaida', 'Dalis nerasta.');
    }

    if (($_POST['veiksmas'] ?? '') === 'istrinti') {
        try {
            istrintiDali($pdo, $dalis, $manoId);
        } catch (RuntimeException $e) {
            grizti('klaida', $e->getMessage(), "d$id");
        }
        grizti('sekme', "„{$dalis['pavadinimas']}“ ištrinta.");
    }

    if (($_POST['veiksmas'] ?? '') === 'redaguoti') {
        [$laukai, $klaidos, $kaina] = tikrintiDali($pdo, $_POST, $manoId, $id);
        if (!$klaidos) {
            issaugotiDali($pdo, $laukai, $kaina, $manoId, $id);
            grizti('sekme', "„{$laukai['pavadinimas']}“ atnaujinta.", "d$id");
        }
        // Klaidos – rodom tą pačią dalį redagavimo lange su įvestomis reikšmėmis
        $redaguojamaId = $id;
    }
}

// --- Mano dalys ---
$dalys = tiekejoDalys($pdo, $manoId, $q);

$puslapioPavadinimas = 'Mano dalys';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Mano siūlomos dalys</h1>

<?= paieska($q, 'Ieškoti tarp savo dalių…') ?>

<?php if (!$dalys): ?>
    <?= tusciaBusena($q !== ''
        ? 'Pagal „' . htmlspecialchars($q) . '“ nieko nerasta. ' . nuorodaTekstu('Rodyti visas', 'dalys.php')
        : 'Jūs dar nesiūlote jokių dalių. ' . nuorodaTekstu('Pridėkite pirmąją →', 'prideti_dalis.php')) ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Pavadinimas', 'Kategorija', 'Gamintojas', 'Modelis', 'Kaina' => 'right', 'Sandėlyje' => 'right', 'Pristatymas' => 'right', 'Užsakymuose' => 'center', 'Veiksmai' => 'paslepta']) ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($dalys as $d): ?>
                    <?php $id = (int)$d['prekes_id']; $pav = $d['pavadinimas']; ?>
                    <tr id="d<?= $id ?>" class="<?= LENTELES_EILUTE ?>">
                        <td class="px-4 py-3 font-medium"><?= htmlspecialchars($pav) ?></td>
                        <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($d['kategorija'] !== '' ? $d['kategorija'] : '—') ?></td>
                        <td class="px-4 py-3"><?= htmlspecialchars($d['gamintojas'] ?? '—') ?></td>
                        <td class="px-4 py-3"><?= htmlspecialchars($d['modelis'] ?? '—') ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right"><?= eur($d['kaina']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <?= (int)$d['kiekis'] > 0 ? (int)$d['kiekis'] . ' vnt.' : '<span class="text-red-600">Nėra</span>' ?>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right text-slate-600"><?= htmlspecialchars($d['pristatymas']) ?></td>
                        <td class="px-4 py-3 text-center text-slate-500"><?= (int)$d['uzsakymu'] ?></td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <div class="flex justify-end gap-1">
                                <?= ikonosMygtukas('redaguoti', "Redaguoti „{$pav}“", ['data-atidaryti' => "redaguoti-$id"]) ?>
                                <?php if ((int)$d['uzsakymu'] === 0): ?>
                                    <form method="post" onsubmit="return confirm(<?= htmlspecialchars(json_encode("Ar tikrai norite ištrinti „{$pav}“?", JSON_UNESCAPED_UNICODE)) ?>);">
                                        <input type="hidden" name="veiksmas" value="istrinti">
                                        <input type="hidden" name="prekes_id" value="<?= $id ?>">
                                        <?= ikonosMygtukas('trinti', "Ištrinti „{$pav}“", ['type' => 'submit'], 'pavojingas') ?>
                                    </form>
                                <?php else: ?>
                                    <?= ikonosMygtukas('trinti', 'Dalis yra užsakymuose, todėl jos ištrinti negalima. Nustatykite kiekį 0.',
                                        ['disabled' => true, 'title' => 'Dalis yra užsakymuose, todėl jos ištrinti negalima. Nustatykite kiekį 0.']) ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Redagavimo popup langai -->
    <?= pasiulymai('kategorijos', kategorijos($pdo)) ?>
    <?php foreach ($dalys as $d): ?>
        <?php
        $id = (int)$d['prekes_id'];
        $suKlaidomis = $id === $redaguojamaId;
        ?>
        <?= dialogoPradzia("redaguoti-$id", 'Redaguoti dalį', ['plotis' => 'max-w-xl', 'atidarytiIskart' => $suKlaidomis]) ?>
            <form method="post" action="dalys.php<?= $q !== '' ? '?q=' . htmlspecialchars(urlencode($q)) : '' ?>" novalidate>
                <input type="hidden" name="veiksmas" value="redaguoti">
                <input type="hidden" name="prekes_id" value="<?= $id ?>">

                <div class="space-y-4 px-6 py-5">
                    <?= dalisLaukai($pdo, $suKlaidomis ? $laukai : dalisFormai($d), $suKlaidomis ? $klaidos : [], (string)$id) ?>
                </div>

                <?= veiksmuJuosta(
                    mygtukas('Atšaukti', 'tekstinis', ['type' => 'button', 'data-uzdaryti' => true]) . mygtukas('Išsaugoti')
                ) ?>
            </form>
        <?= dialogoPabaiga() ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
