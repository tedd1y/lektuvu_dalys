<?php
require __DIR__ . '/../includes/bootstrap.php';

tikrintiRole('Direktorius');

$manoId = (int)$_SESSION['naudotojo_id'];
$roles  = visosRoles($pdo);

$q       = trim($_GET['q'] ?? '');
$filtras = in_array($_GET['role'] ?? '', $roles, true) ? $_GET['role'] : '';

// --- «extend» Pakeisti naudotojo teisę ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nauja = $_POST['tipas'] ?? '';
    try {
        $n = keistiRole($pdo, (int)($_POST['naudotojo_id'] ?? 0), $nauja, $manoId);
    } catch (RuntimeException $e) {
        grizti('klaida', $e->getMessage());
    }
    grizti('sekme', "{$n['vardas']} {$n['pavarde']}: prieiga pakeista iš „" . rolesPavadinimas($n['tipas'])
        . '“ į „' . rolesPavadinimas($nauja) . '“.');
}

// --- Peržiūrėti naudotojus ---
$naudotojai = naudotojuSarasas($pdo, $q, $filtras);
$roliuParinktys = array_combine($roles, array_map('rolesPavadinimas', $roles));

$puslapioPavadinimas = 'Naudotojai';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="mb-6 text-2xl font-semibold">Naudotojai</h1>

<?= paieska($q, 'Ieškoti pagal vardą, įmonę ar el. paštą…', [],
    pasirinkimas('role', 'Prieiga', ['' => 'Visos prieigos'] + $roliuParinktys, $filtras,
        ['be_etiketes' => true, 'onchange' => 'this.form.submit()', 'class' => 'sm:w-56']),
    $q !== '' || $filtras !== '' ? mygtukas('Rodyti visus', 'tekstinis', ['href' => 'naudotojai.php']) : '') ?>

<?php if (!$naudotojai): ?>
    <?= tusciaBusena('Naudotojų nerasta.') ?>
<?php else: ?>
    <div class="<?= LENTELES_REMAS ?>">
        <table class="<?= LENTELE ?>">
            <?= lentelesGalva(['Vardas, pavardė', 'Įmonė', 'El. paštas', 'Telefonas', 'Prieiga', 'Keisti prieigą' => 'paslepta']) ?>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($naudotojai as $n): ?>
                    <?php $nid = (int)$n['naudotojo_id']; $asPats = $nid === $manoId; $vardas = $n['vardas'] . ' ' . $n['pavarde']; ?>
                    <tr class="<?= LENTELES_EILUTE ?>">
                        <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-800">
                            <?= htmlspecialchars($vardas) ?>
                            <?php if ($asPats): ?><span class="ml-1 text-xs font-normal text-slate-400">(jūs)</span><?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars($n['pavadinimas'] ?? '—') ?></td>
                        <td class="px-4 py-3"><?= nuorodaTekstu($n['pastas'], 'mailto:' . $n['pastas']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= htmlspecialchars($n['telefonas'] ?? '—') ?></td>
                        <td class="px-4 py-3"><?= roleZenkliukas($n['tipas']) ?></td>
                        <td class="px-4 py-3 text-right">
                            <?= ikonosMygtukas('redaguoti', "Keisti $vardas prieigą",
                                $asPats ? ['disabled' => true] : ['data-atidaryti' => "role-$nid"]) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- «extend» Pakeisti naudotojo prieigą – popup langai -->
    <?php foreach ($naudotojai as $n): ?>
        <?php $nid = (int)$n['naudotojo_id']; if ($nid === $manoId) continue; ?>
        <?= dialogoPradzia("role-$nid", $n['vardas'] . ' ' . $n['pavarde'], [
            'plotis' => 'max-w-md',
            'po'     => '<p class="text-sm text-slate-500">' . htmlspecialchars($n['pastas']) . '</p>',
        ]) ?>
            <form method="post" action="<?= htmlspecialchars(uzklausosNuoroda([], ['q', 'role'])) ?>"
                  onsubmit="return confirm('Pakeisti naudotojo prieigą į „' + this.tipas.options[this.tipas.selectedIndex].text + '“?');">
                <input type="hidden" name="naudotojo_id" value="<?= $nid ?>">
                <div class="px-6 py-5">
                    <?= pasirinkimas('tipas', 'Prieiga', $roliuParinktys, $n['tipas'], ['id' => "tipas-$nid"]) ?>
                </div>
                <?= veiksmuJuosta(mygtukas('Atšaukti', 'tekstinis', ['type' => 'button', 'data-uzdaryti' => true]) . mygtukas('Išsaugoti')) ?>
            </form>
        <?= dialogoPabaiga() ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
