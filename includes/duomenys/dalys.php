<?php
// Dalys (lentelė `preke`): tikrinimas, įrašymas, paieška ir sąrašai.
// Čia tik duomenys – HTML (formos laukai, mygtukai) yra includes/komponentai.php.

// ---------------------------------------------------------------------------
// Pristatymo laikas ir kategorijos
// ---------------------------------------------------------------------------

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

// Visos jau naudojamos dalių kategorijos (pasiūlymams formoje)
function kategorijos(PDO $pdo): array
{
    return $pdo->query("SELECT DISTINCT kategorija FROM preke WHERE kategorija <> '' ORDER BY kategorija")->fetchAll(PDO::FETCH_COLUMN);
}

// ---------------------------------------------------------------------------
// Pridėjimas, redagavimas, trynimas (tiekėjas)
// ---------------------------------------------------------------------------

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

// Dalies reikšmės formai iš DB eilutės (kaina – su kableliu, kaip įveda naudotojas)
function dalisFormai(array $d): array
{
    return [
        'pavadinimas' => $d['pavadinimas'],
        'kategorija'  => $d['kategorija'] ?? '',
        'gamintojas'  => $d['gamintojas'] ?? '',
        'modelis'     => $d['modelis'] ?? '',
        'kaina'       => number_format((float)$d['kaina'], 2, ',', ''),
        'kiekis'      => (string)$d['kiekis'],
        'pristatymas' => (string)$d['pristatymas'],
    ];
}

// Tiekėjo dalis arba null (svetimų dalių nei redaguoti, nei trinti negalima)
function tiekejoDalis(PDO $pdo, int $prekesId, int $tiekejoId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM preke WHERE prekes_id = ? AND tiekejo_id = ?');
    $stmt->execute([$prekesId, $tiekejoId]);
    return $stmt->fetch() ?: null;
}

// Ištrina tiekėjo dalį. Dalies, kuri jau yra užsakymuose, ištrinti negalima (išliktų užsakymų istorija).
function istrintiDali(PDO $pdo, array $dalis, int $tiekejoId): void
{
    $stmt = $pdo->prepare('SELECT COUNT(DISTINCT uzsakymo_id) FROM uzsakymo_preke WHERE prekes_id = ?');
    $stmt->execute([$dalis['prekes_id']]);
    $uzsakymu = (int)$stmt->fetchColumn();

    if ($uzsakymu > 0) {
        throw new RuntimeException("„{$dalis['pavadinimas']}“ ištrinti negalima, nes ji yra $uzsakymu užsakyme(-uose). "
            . 'Jei nebenorite jos siūlyti, nustatykite kiekį 0.');
    }

    $pdo->prepare('DELETE FROM preke WHERE prekes_id = ? AND tiekejo_id = ?')->execute([$dalis['prekes_id'], $tiekejoId]);
}

// ---------------------------------------------------------------------------
// Sąrašai
// ---------------------------------------------------------------------------

// Tiekėjo dalys su užsakymų, kuriuose jos yra, skaičiumi. $q – paieška pagal pavadinimą, gamintoją, modelį.
function tiekejoDalys(PDO $pdo, int $tiekejoId, string $q = ''): array
{
    $sql = 'SELECT p.*, COUNT(DISTINCT up.uzsakymo_id) AS uzsakymu
            FROM preke p
            LEFT JOIN uzsakymo_preke up ON up.prekes_id = p.prekes_id
            WHERE p.tiekejo_id = ?';
    $params = [$tiekejoId];
    if ($q !== '') {
        $sql .= ' AND (p.pavadinimas LIKE ? OR p.gamintojas LIKE ? OR p.modelis LIKE ?)';
        array_push($params, likeReiksme($q), likeReiksme($q), likeReiksme($q));
    }
    $stmt = $pdo->prepare($sql . ' GROUP BY p.prekes_id ORDER BY p.pavadinimas');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Visų tiekėjų dalys, sugrupuotos pagal tiekėją: [tiekejo_id => [dalis, …]]
function dalysPagalTiekeja(PDO $pdo): array
{
    $grupes = [];
    foreach ($pdo->query(
        "SELECT p.prekes_id, p.tiekejo_id, p.pavadinimas, p.gamintojas, p.modelis, p.kaina, p.kiekis, p.pristatymas
         FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
         WHERE n.tipas = 'Tiekejas'
         ORDER BY p.pavadinimas"
    ) as $p) {
        $grupes[$p['tiekejo_id']][] = $p;
    }
    return $grupes;
}

// ---------------------------------------------------------------------------
// Dalių paieška ir palyginimas (vadybininkas)
// ---------------------------------------------------------------------------

// Rikiavimo būdai: raktas => [tekstas sąraše, ORDER BY]
const DALIU_RIKIAVIMAI = [
    'kaina'            => ['Kaina ↑',         'p.kaina ASC, p.pavadinimas ASC'],
    'kaina_desc'       => ['Kaina ↓',         'p.kaina DESC, p.pavadinimas ASC'],
    'pavadinimas'      => ['Pavadinimas A–Z', 'p.pavadinimas ASC, p.kaina ASC'],
    'pavadinimas_desc' => ['Pavadinimas Z–A', 'p.pavadinimas DESC, p.kaina ASC'],
    'pristatymas'      => ['Pristatymas ↑',   'p.pristatymas ASC, p.kaina ASC'],   // ENUM rikiuojamas pagal eilės tvarką
    'gamintojas'       => ['Gamintojas A–Z',  'p.gamintojas IS NULL, p.gamintojas ASC, p.kaina ASC'],
    'modelis'          => ['Modelis A–Z',     'p.modelis IS NULL, p.modelis ASC, p.kaina ASC'],
];

// Stulpeliai, kuriuos grąžina paieškos užklausos (dalis + tiekėjo rodomas vardas)
function paieskosStulpeliai(): string
{
    return 'p.prekes_id, p.pavadinimas, p.kategorija, p.gamintojas, p.modelis, p.kaina, p.kiekis, p.pristatymas, p.tiekejo_id, '
         . rodomasVardasSql('n') . ' AS tiekejas';
}

// Paieška pagal filtrus (be filtrų – visos dalys).
// $filtrai: q, tiekejas (id), kategorija, gamintojas, modelis, pristatymas; $rik – DALIU_RIKIAVIMAI raktas
function ieskotiDaliu(PDO $pdo, array $filtrai, string $rik): array
{
    $salygos = ['1'];
    $params  = [];
    $like = [
        'q'          => 'p.pavadinimas',
        'kategorija' => 'p.kategorija',
        'gamintojas' => 'p.gamintojas',
        'modelis'    => 'p.modelis',
    ];
    foreach ($like as $raktas => $stulpelis) {
        if (($filtrai[$raktas] ?? '') !== '') {
            $salygos[] = "$stulpelis LIKE ?";
            $params[]  = likeReiksme($filtrai[$raktas]);
        }
    }
    if (!empty($filtrai['tiekejas']))         { $salygos[] = 'p.tiekejo_id = ?';  $params[] = (int)$filtrai['tiekejas']; }
    if (($filtrai['pristatymas'] ?? '') !== '') { $salygos[] = 'p.pristatymas = ?'; $params[] = $filtrai['pristatymas']; }

    $stmt = $pdo->prepare(
        'SELECT ' . paieskosStulpeliai() . '
         FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
         WHERE ' . implode(' AND ', $salygos) . '
         ORDER BY ' . DALIU_RIKIAVIMAI[$rik][1]
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Viena dalis su tiekėjo vardu (palyginimui) arba null
function dalisPaieskai(PDO $pdo, int $prekesId): ?array
{
    $stmt = $pdo->prepare('SELECT ' . paieskosStulpeliai() . ' FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id WHERE p.prekes_id = ?');
    $stmt->execute([$prekesId]);
    return $stmt->fetch() ?: null;
}

// Panašios dalys = kitos dalys (bet kurio tiekėjo, ir to paties) su TUO PAČIU modeliu. Kategorija tik atmeta:
//   abi kategorijos užpildytos ir skiriasi → nerodom;
//   sutampa arba bent viena tuščia        → rodom (pirma – tos pačios kategorijos).
// Dalis be modelio panašių neturi.
function panasiosDalys(PDO $pdo, array $dalis, string $rik): array
{
    $modelis    = trim((string)$dalis['modelis']);
    $kategorija = trim((string)$dalis['kategorija']);
    if ($modelis === '') {
        return [];
    }

    $stmt = $pdo->prepare(
        'SELECT ' . paieskosStulpeliai() . "
         FROM preke p JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
         WHERE p.prekes_id <> :dalis
           AND p.modelis = :modelis
           AND (:kategorija1 = '' OR TRIM(p.kategorija) = '' OR p.kategorija = :kategorija2)
         ORDER BY (:kategorija3 <> '' AND p.kategorija = :kategorija4) DESC, " . DALIU_RIKIAVIMAI[$rik][1] . '
         LIMIT 20'
    );
    $stmt->execute([
        'dalis'       => $dalis['prekes_id'],
        'modelis'     => $modelis,
        'kategorija1' => $kategorija, 'kategorija2' => $kategorija,
        'kategorija3' => $kategorija, 'kategorija4' => $kategorija,
    ]);
    return $stmt->fetchAll();
}
