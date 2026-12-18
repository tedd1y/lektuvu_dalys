<?php
// Bendros pagalbinės funkcijos, nepriklausančios nei vienai temai (dalys, užsakymai, naudotojai).

// ---------------------------------------------------------------------------
// Užklausa ir atsakymas
// ---------------------------------------------------------------------------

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

// Nuoroda į tą patį puslapį: išlaiko dabartinius GET parametrus iš $raktai ir pakeičia $keisti (null – pašalina).
//   uzklausosNuoroda(['dalis' => 12], ['q', 'rik'])  →  "?q=siurblys&rik=kaina&dalis=12"
function uzklausosNuoroda(array $keisti, array $raktai): string
{
    $p = array_merge(array_intersect_key($_GET, array_flip($raktai)), $keisti);
    return '?' . http_build_query(array_filter($p, fn($v) => $v !== null && $v !== ''));
}

// ---------------------------------------------------------------------------
// SQL
// ---------------------------------------------------------------------------

// Vykdo $veiksmas transakcijoje: pavykus – commit, bet kokia klaida – rollback ir klaida metama toliau.
function transakcija(PDO $pdo, callable $veiksmas): mixed
{
    $pdo->beginTransaction();
    try {
        $rezultatas = $veiksmas();
        $pdo->commit();
        return $rezultatas;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// „?, ?, ?“ – vietos IN (...) sąlygai
function sqlVietos(array $reiksmes): string
{
    return implode(', ', array_fill(0, count($reiksmes), '?'));
}

// Reikšmė LIKE paieškai: „50%“ → „%50\%%“ (naudotojo % ir _ neveikia kaip šablonai)
function likeReiksme(string $s): string
{
    return '%' . addcslashes($s, '%_\\') . '%';
}

// Rodomas naudotojo vardas SQL užklausai: įmonės pavadinimas, o jei jo nėra – vardas ir pavardė.
//   "SELECT " . rodomasVardasSql('n') . " AS tiekejas FROM naudotojas n"
function rodomasVardasSql(string $lentele): string
{
    return "COALESCE(NULLIF($lentele.pavadinimas, ''), CONCAT($lentele.vardas, ' ', $lentele.pavarde))";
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

// Tuščią tekstą DB saugom kaip NULL
function arbaNull(string $s): ?string
{
    return $s !== '' ? $s : null;
}

// ---------------------------------------------------------------------------
// Datos ir pinigai
// ---------------------------------------------------------------------------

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
