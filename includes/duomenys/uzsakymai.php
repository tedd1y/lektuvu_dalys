<?php
// Užsakymai (lentelės `uzsakymas` ir `uzsakymo_preke`): pateikimas, keitimas, sąrašai ir statistika.
// Veiksmų funkcijos klaidas naudotojui meta kaip RuntimeException – puslapis jas parodo per grizti().
// Būsenų tekstai ir spalvos – UZSAKYMO_BUSENOS (includes/komponentai.php).

// Ką tiekėjas gali daryti su užsakymu: dabartinė => [nauja => [mygtuko tekstas, žinutė „Užsakymas Nr. N …“]]
const PEREJIMAI = [
    'Pateiktas' => [
        'Priimtas'  => ['Priimti', 'priimtas'],
        'Atsauktas' => ['Atmesti', 'atmestas'],
    ],
    'Priimtas'  => [
        'Ivykdytas' => ['Pažymėti įvykdytu', 'pažymėtas įvykdytu'],
    ],
];

// ORDER BY dalis: užsakymai rikiuojami pagal būsenų eilės tvarką UZSAKYMO_BUSENOS
//   "ORDER BY " . busenuTvarkaSql('u.busena') . ", u.pateikimo_data DESC"
function busenuTvarkaSql(string $stulpelis): string
{
    // Raktai – mūsų pačių konstantos, ne naudotojo įvestis
    return "FIELD($stulpelis, '" . implode("', '", array_keys(UZSAKYMO_BUSENOS)) . "')";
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

// ---------------------------------------------------------------------------
// Pateikimas (vadybininkas)
// ---------------------------------------------------------------------------

// Krepšelis iš naršyklės ([{id, kiekis}, …] JSON) → [prekes_id => kiekis]
function krepselioKiekiai(string $json): array
{
    $duomenys = json_decode($json, true);
    if (!is_array($duomenys) || !$duomenys) {
        throw new RuntimeException('Krepšelis tuščias.');
    }

    $kiekiai = [];
    foreach ($duomenys as $eil) {
        $id = (int)($eil['id'] ?? 0);
        $k  = (int)($eil['kiekis'] ?? 0);
        if ($id <= 0 || $k <= 0) {
            throw new RuntimeException('Neteisingi krepšelio duomenys.');
        }
        $kiekiai[$id] = ($kiekiai[$id] ?? 0) + $k;
    }
    return $kiekiai;
}

// Pateikia užsakymus: kiekvienam tiekėjui – atskiras užsakymas (būseną keičia tas tiekėjas).
// Kainos ir likučiai imami iš DB, dalys rezervuojamos iškart. Grąžina sukurtų užsakymų numerius.
function pateiktiUzsakymus(PDO $pdo, int $vadybininkoId, array $kiekiai): array
{
    return transakcija($pdo, function () use ($pdo, $vadybininkoId, $kiekiai) {
        $stmt = $pdo->prepare('SELECT prekes_id, tiekejo_id, pavadinimas, kaina, kiekis, pristatymas
                               FROM preke WHERE prekes_id IN (' . sqlVietos($kiekiai) . ') FOR UPDATE');
        $stmt->execute(array_keys($kiekiai));
        $prekes = array_column($stmt->fetchAll(), null, 'prekes_id');

        $pagalTiekeja = [];
        foreach ($kiekiai as $id => $k) {
            if (!isset($prekes[$id])) {
                throw new RuntimeException('Viena iš krepšelio dalių nebeegzistuoja. Pašalinkite ją ir bandykite dar kartą.');
            }
            if ($k > (int)$prekes[$id]['kiekis']) {
                throw new RuntimeException('„' . $prekes[$id]['pavadinimas'] . '“ sandėlyje liko tik ' . (int)$prekes[$id]['kiekis'] . ' vnt.');
            }
            $pagalTiekeja[$prekes[$id]['tiekejo_id']][$id] = $k;
        }

        // Užsakymo suma nesaugoma – ji visada skaičiuojama iš eilučių (uzsakymo_preke.suma)
        $naujasUzsakymas = $pdo->prepare("INSERT INTO uzsakymas (vadybininko_id, pristatymo_data, busena) VALUES (?, ?, 'Pateiktas')");
        $naujaEilute     = $pdo->prepare('INSERT INTO uzsakymo_preke (uzsakymo_id, prekes_id, kiekis, suma) VALUES (?, ?, ?, ?)');
        $mazintiLikuti   = $pdo->prepare('UPDATE preke SET kiekis = kiekis - ? WHERE prekes_id = ?');
        $sukurti = [];

        foreach ($pagalTiekeja as $eilutes) {
            // Užsakymas pristatomas, kai atkeliauja ilgiausiai keliaujanti dalis:
            // max(pristatymo laikų) darbo dienomis nuo šiandien („4 - 5 d.“ → 5, „8+ d.“ → 8)
            $laikai = array_filter(array_map(fn($id) => pristatymoDienos($prekes[$id]['pristatymas']), array_keys($eilutes)));
            $pristatymoData = $laikai ? poDarboDienu((int)max($laikai))->format('Y-m-d') : null;

            $naujasUzsakymas->execute([$vadybininkoId, $pristatymoData]);
            $uzsakymoId = (int)$pdo->lastInsertId();
            $sukurti[] = $uzsakymoId;

            foreach ($eilutes as $id => $k) {
                $naujaEilute->execute([$uzsakymoId, $id, $k, round($k * (float)$prekes[$id]['kaina'], 2)]);
                $mazintiLikuti->execute([$k, $id]);
            }
        }
        return $sukurti;
    });
}

// ---------------------------------------------------------------------------
// Keitimas ir atšaukimas (vadybininkas) – tik kol užsakymas „Pateiktas“
// ---------------------------------------------------------------------------

// Užrakina vadybininko užsakymą (FOR UPDATE) ir patikrina, kad jį dar galima keisti
function uzrakintiKeiciamaUzsakyma(PDO $pdo, int $uzsakymoId, int $vadybininkoId): void
{
    $stmt = $pdo->prepare('SELECT busena FROM uzsakymas WHERE uzsakymo_id = ? AND vadybininko_id = ? FOR UPDATE');
    $stmt->execute([$uzsakymoId, $vadybininkoId]);
    $busena = $stmt->fetchColumn();

    if ($busena === false) {
        throw new RuntimeException('Užsakymas nerastas.');
    }
    if ($busena !== 'Pateiktas') {
        throw new RuntimeException('Keisti ar atšaukti galima tik užsakymą, kurio būsena „Pateiktas“.');
    }
}

function atsauktiUzsakyma(PDO $pdo, int $uzsakymoId, int $vadybininkoId): void
{
    transakcija($pdo, function () use ($pdo, $uzsakymoId, $vadybininkoId) {
        uzrakintiKeiciamaUzsakyma($pdo, $uzsakymoId, $vadybininkoId);
        grazintiLikuti($pdo, $uzsakymoId);
        $pdo->prepare("UPDATE uzsakymas SET busena = 'Atsauktas' WHERE uzsakymo_id = ?")->execute([$uzsakymoId]);
    });
}

// Pakeičia eilučių kiekius. $nauji: [eilutes_id => kiekis]; 0 – eilutė pašalinama.
// Vieneto kaina lieka tokia, kokia buvo pateikiant užsakymą.
function redaguotiUzsakyma(PDO $pdo, int $uzsakymoId, int $vadybininkoId, array $nauji): void
{
    transakcija($pdo, function () use ($pdo, $uzsakymoId, $vadybininkoId, $nauji) {
        uzrakintiKeiciamaUzsakyma($pdo, $uzsakymoId, $vadybininkoId);

        $stmt = $pdo->prepare(
            'SELECT up.eilutes_id, up.prekes_id, up.kiekis, up.suma, p.pavadinimas, p.kiekis AS sandelyje
             FROM uzsakymo_preke up JOIN preke p ON p.prekes_id = up.prekes_id
             WHERE up.uzsakymo_id = ? FOR UPDATE'
        );
        $stmt->execute([$uzsakymoId]);
        $eilutes = $stmt->fetchAll();

        $naujasKiekis = fn(array $e) => (int)($nauji[$e['eilutes_id']] ?? $e['kiekis']);

        $liks = 0;
        foreach ($eilutes as $e) {
            $k = $naujasKiekis($e);
            if ($k < 0) {
                throw new RuntimeException('Kiekis negali būti neigiamas.');
            }
            // Užsakytas kiekis jau atimtas iš sandėlio, tad galima turėti iki (likutis + dabar užsakyta)
            $galima = (int)$e['sandelyje'] + (int)$e['kiekis'];
            if ($k > $galima) {
                throw new RuntimeException('„' . $e['pavadinimas'] . '“ galima užsakyti daugiausiai ' . $galima . ' vnt.');
            }
            if ($k > 0) $liks++;
        }
        if ($liks === 0) {
            throw new RuntimeException('Užsakyme turi likti bent viena dalis. Jei užsakymas nebereikalingas – atšaukite jį.');
        }

        $atnaujinti = $pdo->prepare('UPDATE uzsakymo_preke SET kiekis = ?, suma = ? WHERE eilutes_id = ?');
        $istrinti   = $pdo->prepare('DELETE FROM uzsakymo_preke WHERE eilutes_id = ?');
        $likutis    = $pdo->prepare('UPDATE preke SET kiekis = kiekis - ? WHERE prekes_id = ?');
        foreach ($eilutes as $e) {
            $k = $naujasKiekis($e);
            $likutis->execute([$k - (int)$e['kiekis'], $e['prekes_id']]);   // padidinus – atimam, sumažinus – grąžinam
            if ($k === 0) {
                $istrinti->execute([$e['eilutes_id']]);
            } else {
                $vnt = (float)$e['suma'] / (int)$e['kiekis'];
                $atnaujinti->execute([$k, round($vnt * $k, 2), $e['eilutes_id']]);
            }
        }
    });
}

// ---------------------------------------------------------------------------
// Būsenos keitimas (tiekėjas)
// ---------------------------------------------------------------------------

// Pakeičia užsakymo būseną pagal PEREJIMAI. Grąžina buvusią būseną (žinutei).
function keistiBusena(PDO $pdo, int $uzsakymoId, string $nauja, int $tiekejoId): string
{
    return transakcija($pdo, function () use ($pdo, $uzsakymoId, $nauja, $tiekejoId) {
        $stmt = $pdo->prepare('SELECT busena FROM uzsakymas WHERE uzsakymo_id = ? FOR UPDATE');
        $stmt->execute([$uzsakymoId]);
        $dabartine = $stmt->fetchColumn();

        $stmt = $pdo->prepare('SELECT p.tiekejo_id FROM uzsakymo_preke up JOIN preke p ON p.prekes_id = up.prekes_id
                               WHERE up.uzsakymo_id = ? FOR UPDATE');
        $stmt->execute([$uzsakymoId]);
        $tiekejai = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $manu = count(array_filter($tiekejai, fn($t) => $t === $tiekejoId));

        if ($dabartine === false || $manu === 0) {
            throw new RuntimeException('Užsakymas nerastas.');
        }
        if ($manu !== count($tiekejai)) {
            throw new RuntimeException('Šiame užsakyme yra ir kitų tiekėjų dalių, todėl jo būsenos pakeisti negalite.');
        }
        if (!isset(PEREJIMAI[$dabartine][$nauja])) {
            throw new RuntimeException('Šio užsakymo būsenos pakeisti į pasirinktą negalima.');
        }

        // Likutis sumažintas jau pateikiant užsakymą – atmetus jį grąžinam į sandėlį
        if ($nauja === 'Atsauktas') {
            grazintiLikuti($pdo, $uzsakymoId);
        }
        $pdo->prepare('UPDATE uzsakymas SET busena = ? WHERE uzsakymo_id = ?')->execute([$nauja, $uzsakymoId]);

        return $dabartine;
    });
}

// ---------------------------------------------------------------------------
// Sąrašai
// ---------------------------------------------------------------------------

// Vadybininko užsakymai (naujausi viršuje) su suma iš eilučių. $nr – ieškomas užsakymo numeris.
function vadybininkoUzsakymai(PDO $pdo, int $vadybininkoId, string $busena = '', ?int $nr = null): array
{
    $sql = 'SELECT u.uzsakymo_id, u.pateikimo_data, u.pristatymo_data, u.busena,
                   (SELECT COALESCE(SUM(up.suma), 0) FROM uzsakymo_preke up WHERE up.uzsakymo_id = u.uzsakymo_id) AS suma
            FROM uzsakymas u WHERE u.vadybininko_id = ?';
    $params = [$vadybininkoId];
    if ($busena !== '') {
        $sql .= ' AND u.busena = ?';
        $params[] = $busena;
    }
    if ($nr !== null) {
        $sql .= ' AND u.uzsakymo_id = ?';
        $params[] = $nr;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY u.pateikimo_data DESC, u.uzsakymo_id DESC');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Užsakymai, kuriuose yra tiekėjo dalių, su užsakovo (vadybininko) duomenimis. Rikiuojama pagal būseną.
function tiekejoUzsakymai(PDO $pdo, int $tiekejoId, string $busena = ''): array
{
    $sql = "SELECT u.uzsakymo_id, u.pateikimo_data, u.pristatymo_data, u.busena,
                   v.vardas, v.pavarde, v.pavadinimas AS imone, v.pastas, v.telefonas,
                   " . rodomasVardasSql('v') . " AS uzsakovas
            FROM uzsakymas u
            JOIN naudotojas v ON v.naudotojo_id = u.vadybininko_id
            WHERE EXISTS (SELECT 1 FROM uzsakymo_preke up JOIN preke p ON p.prekes_id = up.prekes_id
                          WHERE up.uzsakymo_id = u.uzsakymo_id AND p.tiekejo_id = ?)";
    $params = [$tiekejoId];
    if ($busena !== '') {
        $sql .= ' AND u.busena = ?';
        $params[] = $busena;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY ' . busenuTvarkaSql('u.busena') . ', u.pateikimo_data DESC');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Kiek tiekėjo užsakymų yra kiekvienoje būsenoje (skaičiukai filtrams): [busena => kiekis]
function tiekejoBusenuSkaiciai(PDO $pdo, int $tiekejoId): array
{
    $stmt = $pdo->prepare(
        'SELECT u.busena, COUNT(DISTINCT u.uzsakymo_id)
         FROM uzsakymas u JOIN uzsakymo_preke up ON up.uzsakymo_id = u.uzsakymo_id JOIN preke p ON p.prekes_id = up.prekes_id
         WHERE p.tiekejo_id = ? GROUP BY u.busena'
    );
    $stmt->execute([$tiekejoId]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

// Nurodytų užsakymų eilutės viena užklausa, sugrupuotos: [uzsakymo_id => [eilutė, …]]
// Eilutėje – dalis, jos tiekėjas (tiekejo_id, tiekejas) ir likutis sandėlyje.
function uzsakymuEilutes(PDO $pdo, array $uzsakymuIds): array
{
    if (!$uzsakymuIds) {
        return [];
    }
    $stmt = $pdo->prepare(
        'SELECT up.eilutes_id, up.uzsakymo_id, up.prekes_id, up.kiekis, up.suma,
                p.pavadinimas, p.gamintojas, p.modelis, p.pristatymas, p.kiekis AS sandelyje,
                p.tiekejo_id, ' . rodomasVardasSql('n') . ' AS tiekejas
         FROM uzsakymo_preke up
         JOIN preke p ON p.prekes_id = up.prekes_id
         JOIN naudotojas n ON n.naudotojo_id = p.tiekejo_id
         WHERE up.uzsakymo_id IN (' . sqlVietos($uzsakymuIds) . ')
         ORDER BY up.eilutes_id'
    );
    $stmt->execute(array_values($uzsakymuIds));

    $grupes = [];
    foreach ($stmt->fetchAll() as $e) {
        $grupes[$e['uzsakymo_id']][] = $e;
    }
    return $grupes;
}

// ---------------------------------------------------------------------------
// Statistika (direktorius). Atšaukti užsakymai neįskaičiuojami.
// ---------------------------------------------------------------------------

// Kiek kokių dalių užsakyta, už kokią sumą ir kada bus pristatytos.
// Pristatymo data – vėliausia dar nepristatytų (Pateiktas / Priimtas) užsakymų data.
function uzsakytosDalys(PDO $pdo): array
{
    return $pdo->query(
        "SELECT p.prekes_id, p.pavadinimas, p.gamintojas, p.modelis,
                " . rodomasVardasSql('t') . " AS tiekejas,
                SUM(up.kiekis) AS kiekis,
                SUM(up.suma)   AS suma,
                SUM(u.busena IN ('Pateiktas', 'Priimtas')) AS laukiama,
                MAX(CASE WHEN u.busena IN ('Pateiktas', 'Priimtas') THEN u.pristatymo_data END) AS pristatymo_data
         FROM uzsakymo_preke up
         JOIN uzsakymas u  ON u.uzsakymo_id = up.uzsakymo_id
         JOIN preke p      ON p.prekes_id = up.prekes_id
         JOIN naudotojas t ON t.naudotojo_id = p.tiekejo_id
         WHERE u.busena <> 'Atsauktas'
         GROUP BY p.prekes_id
         ORDER BY kiekis DESC, suma DESC"
    )->fetchAll();
}

// Kiek užsakymų turi dalių su kiekvienu pristatymo intervalu (visi ENUM intervalai, net ir su 0).
// Užsakymas su skirtingų intervalų dalimis įskaičiuojamas į kiekvieną iš jų.
function uzsakymaiPagalPristatyma(PDO $pdo): array
{
    $kiekiai = array_fill_keys(enumReiksmes($pdo, 'preke', 'pristatymas'), 0);
    foreach ($pdo->query(
        "SELECT p.pristatymas, COUNT(DISTINCT u.uzsakymo_id) AS kiek
         FROM uzsakymo_preke up
         JOIN uzsakymas u ON u.uzsakymo_id = up.uzsakymo_id
         JOIN preke p     ON p.prekes_id = up.prekes_id
         WHERE u.busena <> 'Atsauktas'
         GROUP BY p.pristatymas"
    ) as $r) {
        $kiekiai[$r['pristatymas']] = (int)$r['kiek'];
    }
    return $kiekiai;
}
