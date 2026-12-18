<?php
// Naudotojai (lentelė `naudotojas`): prisijungimas, registracija, rolės ir sąrašai.
// Rolių tekstai ir spalvos – ROLES (includes/komponentai.php).

// ---------------------------------------------------------------------------
// Prisijungimas ir registracija
// ---------------------------------------------------------------------------

// Naudotojas, jei el. paštas ir slaptažodis teisingi, kitaip null
function tikrintiPrisijungima(PDO $pdo, string $pastas, string $slaptazodis): ?array
{
    $stmt = $pdo->prepare('SELECT naudotojo_id, vardas, pavarde, slaptazodis, tipas FROM naudotojas WHERE pastas = ?');
    $stmt->execute([$pastas]);
    $naudotojas = $stmt->fetch();

    return $naudotojas && password_verify($slaptazodis, $naudotojas['slaptazodis']) ? $naudotojas : null;
}

// Registracijos formos laukai (be slaptažodžių)
const REGISTRACIJOS_LAUKAI = ['vardas' => '', 'pavarde' => '', 'pavadinimas' => '', 'pastas' => '', 'telefonas' => ''];

// Patikrina registracijos formą. Grąžina [$laukai, $klaidos].
function tikrintiRegistracija(PDO $pdo, array $post): array
{
    $laukai = [];
    foreach (REGISTRACIJOS_LAUKAI as $k => $_) {
        $laukai[$k] = trim((string)($post[$k] ?? ''));
    }
    $slaptazodis = (string)($post['slaptazodis'] ?? '');
    $klaidos = [];

    if ($laukai['vardas'] === '')  $klaidos[] = 'Įveskite vardą.';
    if ($laukai['pavarde'] === '') $klaidos[] = 'Įveskite pavardę.';
    if (!filter_var($laukai['pastas'], FILTER_VALIDATE_EMAIL)) $klaidos[] = 'Įveskite teisingą el. pašto adresą.';
    if (mb_strlen($slaptazodis) < 6) $klaidos[] = 'Slaptažodis turi būti bent 6 simbolių.';
    if ($slaptazodis !== ($post['slaptazodis2'] ?? '')) $klaidos[] = 'Slaptažodžiai nesutampa.';

    if (!$klaidos) {
        $stmt = $pdo->prepare('SELECT 1 FROM naudotojas WHERE pastas = ?');
        $stmt->execute([$laukai['pastas']]);
        if ($stmt->fetch()) {
            $klaidos[] = 'Naudotojas su tokiu el. paštu jau egzistuoja.';
        }
    }
    return [$laukai, $klaidos];
}

// Naujas naudotojas teisių neturi – prieigą vėliau suteikia direktorius
function sukurtiNaudotoja(PDO $pdo, array $laukai, string $slaptazodis): void
{
    $pdo->prepare(
        "INSERT INTO naudotojas (vardas, pavarde, pavadinimas, pastas, slaptazodis, telefonas, tipas)
         VALUES (?, ?, ?, ?, ?, ?, 'Naudotojas')"
    )->execute([
        $laukai['vardas'],
        $laukai['pavarde'],
        arbaNull($laukai['pavadinimas']),
        $laukai['pastas'],
        password_hash($slaptazodis, PASSWORD_DEFAULT),
        arbaNull($laukai['telefonas']),
    ]);
}

// ---------------------------------------------------------------------------
// Rolės (direktorius)
// ---------------------------------------------------------------------------

// Galimos rolės imamos iš DB ENUM, tad pridėjus naują kodo keisti nereikės
function visosRoles(PDO $pdo): array
{
    return enumReiksmes($pdo, 'naudotojas', 'tipas');
}

// Pakeičia naudotojo rolę. Grąžina naudotoją su buvusia role (žinutei).
function keistiRole(PDO $pdo, int $naudotojoId, string $nauja, int $direktoriausId): array
{
    if ($naudotojoId === $direktoriausId) {
        throw new RuntimeException('Savo prieigos pakeisti negalite.');
    }
    if (!in_array($nauja, visosRoles($pdo), true)) {
        throw new RuntimeException('Neteisinga prieiga.');
    }

    $stmt = $pdo->prepare('SELECT vardas, pavarde, tipas FROM naudotojas WHERE naudotojo_id = ?');
    $stmt->execute([$naudotojoId]);
    $naudotojas = $stmt->fetch();
    if (!$naudotojas) {
        throw new RuntimeException('Naudotojas nerastas.');
    }
    if ($naudotojas['tipas'] === $nauja) {
        throw new RuntimeException('Naudotojas jau turi šią prieigą.');
    }

    $pdo->prepare('UPDATE naudotojas SET tipas = ? WHERE naudotojo_id = ?')->execute([$nauja, $naudotojoId]);
    return $naudotojas;
}

// ---------------------------------------------------------------------------
// Sąrašai
// ---------------------------------------------------------------------------

// Visi naudotojai. $q – paieška pagal vardą, įmonę, el. paštą; $role – tik šios rolės.
function naudotojuSarasas(PDO $pdo, string $q = '', string $role = ''): array
{
    $sql = 'SELECT naudotojo_id, vardas, pavarde, pavadinimas, pastas, telefonas, tipas FROM naudotojas WHERE 1';
    $params = [];
    if ($q !== '') {
        $sql .= " AND (CONCAT(vardas, ' ', pavarde) LIKE ? OR pavadinimas LIKE ? OR pastas LIKE ?)";
        array_push($params, likeReiksme($q), likeReiksme($q), likeReiksme($q));
    }
    if ($role !== '') {
        $sql .= ' AND tipas = ?';
        $params[] = $role;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY pavarde, vardas');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Tiekėjai su jų dalių skaičiumi. $q – paieška pagal įmonės pavadinimą arba vardą ir pavardę.
function tiekejuSarasas(PDO $pdo, string $q = ''): array
{
    $sql = "SELECT n.naudotojo_id, n.vardas, n.pavarde, n.pavadinimas, n.pastas, n.telefonas,
                   " . rodomasVardasSql('n') . " AS rodomas,
                   COUNT(p.prekes_id) AS prekiu_sk
            FROM naudotojas n
            LEFT JOIN preke p ON p.tiekejo_id = n.naudotojo_id
            WHERE n.tipas = 'Tiekejas'";
    $params = [];
    if ($q !== '') {
        $sql .= " AND (n.pavadinimas LIKE ? OR CONCAT(n.vardas, ' ', n.pavarde) LIKE ?)";
        $params = [likeReiksme($q), likeReiksme($q)];
    }
    $stmt = $pdo->prepare($sql . ' GROUP BY n.naudotojo_id ORDER BY rodomas');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Tiekėjai filtrui: [naudotojo_id => rodomas vardas]
function tiekejuParinktys(PDO $pdo): array
{
    return $pdo->query(
        "SELECT n.naudotojo_id, " . rodomasVardasSql('n') . " AS pav
         FROM naudotojas n WHERE n.tipas = 'Tiekejas' ORDER BY pav"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
}
