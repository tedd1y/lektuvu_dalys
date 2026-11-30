<?php

require_once __DIR__ . '/komponentai.php';

// Mygtukas „Į krepšelį“ (ikona, fiksuoto dydžio) – duomenis paima includes/krepselis.js
function krepselioMygtukas(array $preke, string $tiekejas): string
{
    $kiekis = (int)$preke['kiekis'];
    if ($kiekis <= 0) {
        return ikonosMygtukas('krepselis', 'Nėra sandėlyje', ['disabled' => true], 'pagrindinis');
    }

    return ikonosMygtukas('krepselis', 'Įdėti „' . $preke['pavadinimas'] . '“ į krepšelį', [
        'data-i-krepseli'  => true,
        'data-id'          => (int)$preke['prekes_id'],
        'data-pavadinimas' => $preke['pavadinimas'],
        'data-tiekejas'    => $tiekejas,
        'data-gamintojas'  => $preke['gamintojas'] ?? '',
        'data-modelis'     => $preke['modelis'] ?? '',
        'data-kaina'       => $preke['kaina'],
        'data-sandelyje'   => $kiekis,
    ], 'pagrindinis');
}

// Dalies formos laukai (pagal `preke` lentelę)
const DALIES_LAUKAI = ['pavadinimas' => '', 'kategorija' => '', 'gamintojas' => '', 'modelis' => '', 'kaina' => '', 'kiekis' => '', 'pristatymas' => ''];

// Patikrina dalies formą. Naudojama pridedant ir redaguojant.
// Grąžina [$laukai, $klaidos, $kaina]; $isskyrusId – redaguojamos dalies ID (kad nelaikytų jos dublikatu).
function tikrintiDali(PDO $pdo, array $post, int $tiekejoId, int $isskyrusId = 0): array
{
    $laukai = [];
    foreach (DALIES_LAUKAI as $k => $_) {
        $laukai[$k] = trim((string)($post[$k] ?? ''));
    }
    $klaidos = [];

    // pavadinimas VARCHAR(100) NOT NULL
    if ($laukai['pavadinimas'] === '') {
        $klaidos['pavadinimas'] = 'Įveskite dalies pavadinimą.';
    } elseif (mb_strlen($laukai['pavadinimas']) > 100) {
        $klaidos['pavadinimas'] = 'Pavadinimas negali būti ilgesnis nei 100 simbolių.';
    }

    // kategorija VARCHAR(100) NOT NULL
    if ($laukai['kategorija'] === '') {
        $klaidos['kategorija'] = 'Įveskite dalies kategoriją.';
    } elseif (mb_strlen($laukai['kategorija']) > 100) {
        $klaidos['kategorija'] = 'Kategorija negali būti ilgesnė nei 100 simbolių.';
    }

    // gamintojas, modelis VARCHAR(100) NULL
    foreach (['gamintojas' => 'Gamintojo', 'modelis' => 'Modelio'] as $k => $pav) {
        if (mb_strlen($laukai[$k]) > 100) {
            $klaidos[$k] = "$pav pavadinimas negali būti ilgesnis nei 100 simbolių.";
        }
    }

    // kaina DECIMAL(10,2) NOT NULL – leidžiam ir kablelį (12,50)
    $kaina = str_replace([' ', ','], ['', '.'], $laukai['kaina']);
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $kaina) || (float)$kaina <= 0) {
        $klaidos['kaina'] = 'Įveskite teigiamą kainą, pvz. 1250,50 (ne daugiau 2 skaičių po kablelio).';
    }

    // kiekis INT NOT NULL
    if (!preg_match('/^\d{1,9}$/', $laukai['kiekis'])) {
        $klaidos['kiekis'] = 'Kiekis turi būti sveikas skaičius, 0 arba daugiau.';
    }

    // pristatymas ENUM – leidžiamos tik DB nurodytos reikšmės
    if (!in_array($laukai['pristatymas'], enumReiksmes($pdo, 'preke', 'pristatymas'), true)) {
        $klaidos['pristatymas'] = 'Pasirinkite pristatymo laiką.';
    }

    // Tas pats tiekėjas neturėtų turėti dviejų vienodų dalių
    if (!$klaidos) {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM preke
             WHERE tiekejo_id = ? AND prekes_id <> ? AND pavadinimas = ?
               AND COALESCE(gamintojas, "") = ? AND COALESCE(modelis, "") = ?'
        );
        $stmt->execute([$tiekejoId, $isskyrusId, $laukai['pavadinimas'], $laukai['gamintojas'], $laukai['modelis']]);
        if ($stmt->fetch()) {
            $klaidos['pavadinimas'] = 'Jūs jau siūlote dalį tokiu pavadinimu, gamintoju ir modeliu.';
        }
    }

    return [$laukai, $klaidos, $kaina];
}

// Dalies formos laukai. Naudojama pridedant (prideti_dalis.php) ir redaguojant (dalys.php popup).
//   $v – laukų reikšmės, $kl – klaidos, $priesaga – ID priesaga, kai puslapyje kelios formos (pvz. kaina-12)
// Kategorijų pasiūlymus (<datalist id="kategorijos">) puslapis įdeda pats – vieną kartą.
function dalisLaukai(PDO $pdo, array $v, array $kl = [], string $priesaga = ''): string
{
    $id = fn(string $name) => $priesaga !== '' ? "$name-$priesaga" : $name;
    $l  = fn(string $name, string $etikete, array $p = []) =>
        laukas($name, $etikete, $v[$name], ['id' => $id($name), 'klaida' => $kl[$name] ?? null] + $p);

    // „Pasirinkite…“ tik kol pristatymas dar nepasirinktas (naujai daliai)
    $pristatymai = ($v['pristatymas'] === '' ? ['' => 'Pasirinkite…'] : []) + pristatymoParinktys($pdo);

    return $l('pavadinimas', 'Pavadinimas', ['required' => true, 'maxlength' => 100, 'placeholder' => 'pvz. Hidraulinis siurblys'])
        . '<div class="grid gap-4 sm:grid-cols-2">'
        . $l('gamintojas', 'Gamintojas', ['maxlength' => 100, 'placeholder' => 'pvz. Parker'])
        . $l('modelis', 'Modelis', ['maxlength' => 100, 'placeholder' => 'pvz. PV-200'])
        . '</div><div class="grid gap-4 sm:grid-cols-2">'
        . $l('kaina', 'Kaina', ['required' => true, 'inputmode' => 'decimal', 'placeholder' => '0,00', 'priedas' => '€'])
        . $l('kiekis', 'Kiekis sandėlyje', ['required' => true, 'type' => 'number', 'min' => 0, 'inputmode' => 'numeric', 'placeholder' => '0', 'priedas' => 'vnt.'])
        . '</div><div class="grid gap-4 sm:grid-cols-2">'
        . $l('kategorija', 'Kategorija', ['required' => true, 'maxlength' => 100, 'placeholder' => 'pvz. Hidraulika', 'list' => 'kategorijos'])
        . pasirinkimas('pristatymas', 'Pristatymo laikas', $pristatymai, $v['pristatymas'],
            ['id' => $id('pristatymas'), 'required' => true, 'klaida' => $kl['pristatymas'] ?? null])
        . '</div>';
}

// Įrašo patikrintą dalį (po tikrintiDali()): be $prekesId – nauja, su juo – atnaujina tiekėjo dalį.
// Stulpeliai imami iš DALIES_LAUKAI, tad INSERT ir UPDATE visada sutampa.
function issaugotiDali(PDO $pdo, array $laukai, string $kaina, int $tiekejoId, int $prekesId = 0): void
{
    $stulpeliai = array_keys(DALIES_LAUKAI);
    $reiksmes = array_map(fn(string $k) => match ($k) {
        'gamintojas', 'modelis' => arbaNull($laukai[$k]),
        'kaina'                 => $kaina,
        'kiekis'                => (int)$laukai[$k],
        default                 => $laukai[$k],
    }, $stulpeliai);

    if ($prekesId > 0) {
        $set = implode(', ', array_map(fn($k) => "$k = ?", $stulpeliai));
        $pdo->prepare("UPDATE preke SET $set WHERE prekes_id = ? AND tiekejo_id = ?")
            ->execute([...$reiksmes, $prekesId, $tiekejoId]);
    } else {
        $vietos = implode(', ', array_fill(0, count($stulpeliai), '?'));
        $pdo->prepare('INSERT INTO preke (tiekejo_id, ' . implode(', ', $stulpeliai) . ") VALUES (?, $vietos)")
            ->execute([$tiekejoId, ...$reiksmes]);
    }
}

// Rodomas naudotojo vardas SQL užklausai: įmonės pavadinimas, o jei jo nėra – vardas ir pavardė.
//   "SELECT " . rodomasVardasSql('n') . " AS tiekejas FROM naudotojas n"
function rodomasVardasSql(string $lentele): string
{
    return "COALESCE(NULLIF($lentele.pavadinimas, ''), CONCAT($lentele.vardas, ' ', $lentele.pavarde))";
}

// ORDER BY dalis: užsakymai rikiuojami pagal būsenų eilės tvarką UZSAKYMO_BUSENOS
//   "ORDER BY " . busenuTvarkaSql('u.busena') . ", u.pateikimo_data DESC"
function busenuTvarkaSql(string $stulpelis): string
{
    // Raktai – mūsų pačių konstantos, ne naudotojo įvestis
    return "FIELD($stulpelis, '" . implode("', '", array_keys(UZSAKYMO_BUSENOS)) . "')";
}

// Tuščią tekstą DB saugom kaip NULL
function arbaNull(string $s): ?string
{
    return $s !== '' ? $s : null;
}

// Likutis sandėlyje. krepselis.js atima tai, kas jau įdėta į krepšelį.
function likutis(array $preke): string
{
    $kiekis = (int)$preke['kiekis'];
    $tekstas = $kiekis > 0 ? $kiekis . ' vnt.' : '<span class="text-red-600">Nėra</span>';
    return '<span data-likutis="' . (int)$preke['prekes_id'] . '" data-sandelyje="' . $kiekis . '">' . $tekstas . '</span>';
}

// Atšaukus / atmetus užsakymą – jo dalių kiekiai grąžinami į sandėlį
function grazintiLikuti(PDO $pdo, int $uzsakymoId): void
{
    $pdo->prepare(
        'UPDATE preke p JOIN uzsakymo_preke up ON up.prekes_id = p.prekes_id
         SET p.kiekis = p.kiekis + up.kiekis
         WHERE up.uzsakymo_id = ?'
    )->execute([$uzsakymoId]);
}

// Visos jau naudojamos dalių kategorijos (pasiūlymams formoje)
function kategorijos(PDO $pdo): array
{
    return $pdo->query("SELECT DISTINCT kategorija FROM preke WHERE kategorija <> '' ORDER BY kategorija")->fetchAll(PDO::FETCH_COLUMN);
}

// ENUM stulpelio galimos reikšmės iš DB (pvz. preke.pristatymas → ['1 - 3 d.', '4 - 5 d.', …]).
// Pakeitus ENUM DB, formos ir filtrai atsinaujina patys.
function enumReiksmes(PDO $pdo, string $lentele, string $stulpelis): array
{
    static $kesas = [];
    $raktas = "$lentele.$stulpelis";
    if (!isset($kesas[$raktas])) {
        $stmt = $pdo->prepare('SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $stmt->execute([$lentele, $stulpelis]);
        preg_match_all("/'((?:[^']|'')*)'/", (string)$stmt->fetchColumn(), $m);
        $kesas[$raktas] = array_map(fn($r) => str_replace("''", "'", $r), $m[1]);
    }
    return $kesas[$raktas];
}

// ENUM reikšmės kaip pasirinkimo parinktys: ['1 - 3 d.' => '1 - 3 d.', …]
function pristatymoParinktys(PDO $pdo): array
{
    $r = enumReiksmes($pdo, 'preke', 'pristatymas');
    return array_combine($r, $r);
}

// Didžiausias dienų skaičius iš pristatymo intervalo: „4 - 5 d.“ → 5, „8+ d.“ → 8
function pristatymoDienos(?string $pristatymas): ?int
{
    if (!$pristatymas || !preg_match_all('/\d+/', $pristatymas, $m)) return null;
    return max(array_map('intval', $m[0]));
}

// Data po N darbo dienų (savaitgaliai praleidžiami)
function poDarboDienu(int $dienos, ?DateTimeImmutable $nuo = null): DateTimeImmutable
{
    $data = $nuo ?? new DateTimeImmutable('today');
    while ($dienos > 0) {
        $data = $data->modify('+1 day');
        if ((int)$data->format('N') <= 5) {   // 1–5 = pirmadienis–penktadienis
            $dienos--;
        }
    }
    return $data;
}

// Suma eurais: 1234.5 → „1 234,50 €“
function eur($suma): string
{
    return number_format((float)$suma, 2, ',', ' ') . ' €';
}

// POST → redirect: išsaugo žinutę ir grąžina į tą patį puslapį su ta pačia užklausa (filtrai, paieška).
// $inkaras – elemento id (pvz. „u12“), kurį atidaryti po perkrovimo.
function grizti(string $tipas, string $tekstas, string $inkaras = ''): never
{
    $_SESSION['zinute'] = ['tipas' => $tipas, 'tekstas' => $tekstas];
    $uzklausa = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: ' . basename($_SERVER['SCRIPT_NAME'])
        . ($uzklausa !== '' ? "?$uzklausa" : '')
        . ($inkaras !== '' ? "#$inkaras" : ''));
    exit;
}
