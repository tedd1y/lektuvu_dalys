<?php
// Pakartotinai naudojami sąsajos komponentai.
// Kiekviena funkcija grąžina HTML eilutę, pvz. echo mygtukas('Išsaugoti');
// Tekstai (etiketės, pavadinimai) ekranuojami funkcijų viduje.

// ---------------------------------------------------------------------------
// Pagalbinės
// ---------------------------------------------------------------------------

// ['name' => 'q', 'required' => true, 'disabled' => false] → ' name="q" required'
function attr(array $attr): string
{
    $html = '';
    foreach ($attr as $k => $v) {
        if ($v === null || $v === false) continue;
        $html .= $v === true ? " $k" : " $k=\"" . htmlspecialchars((string)$v) . '"';
    }
    return $html;
}

// Sujungia numatytas klases su papildomomis iš $attr['class']
function suKlasemis(string $klases, array $attr): array
{
    $attr['class'] = trim($klases . ' ' . ($attr['class'] ?? ''));
    return $attr;
}

// ---------------------------------------------------------------------------
// Ikonos (Heroicons, outline)
// ---------------------------------------------------------------------------

const IKONOS = [
    'akis'        => ['M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z', 'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z'],
    'redaguoti'   => ['m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10'],
    'trinti'      => ['m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0'],
    'krepselis'   => ['M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z'],
    'svarstykles' => ['M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0 0 12 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 0 1-2.031.352 5.988 5.988 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L18.75 4.971Zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 0 1-2.031.352 5.989 5.989 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L5.25 4.971Z'],
    'dalys'       => ['m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0-3-3m3 3 3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z'],
    'uzdaryti'    => ['M6 18 18 6M6 6l12 12'],
    'rodykle'     => ['m8.25 4.5 7.5 7.5-7.5 7.5'],
];

function ikona(string $vardas, string $klase = 'h-4 w-4'): string
{
    $keliai = '';
    foreach (IKONOS[$vardas] ?? [] as $d) {
        $keliai .= '<path stroke-linecap="round" stroke-linejoin="round" d="' . $d . '"/>';
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" class="' . $klase . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">' . $keliai . '</svg>';
}

// ---------------------------------------------------------------------------
// Mygtukai
// ---------------------------------------------------------------------------

const FOKUSAS = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-1';

const MYGTUKU_VARIANTAI = [
    'pagrindinis' => 'bg-primary text-white hover:bg-primary-700 border border-primary hover:border-primary-700',
    'antrinis'    => 'bg-white text-slate-700 border border-slate-300 hover:bg-slate-50',
    'pavojingas'  => 'bg-white text-red-600 border border-red-300 hover:bg-red-50',
    'tekstinis'   => 'text-slate-600 border border-transparent hover:bg-slate-100',
];

// Teksto mygtukas. Su 'href' atribute tampa nuoroda <a>.
//   mygtukas('Išsaugoti')
//   mygtukas('Atšaukti', 'tekstinis', ['type' => 'button', 'data-uzdaryti' => true])
//   mygtukas('Pridėti dalį', 'pagrindinis', ['href' => 'prideti_dalis.php'])
function mygtukas(string $tekstas, string $variantas = 'pagrindinis', array $attr = []): string
{
    $klases = 'inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-medium whitespace-nowrap transition-colors '
            . 'disabled:opacity-50 disabled:cursor-not-allowed '
            . FOKUSAS . ' ' . MYGTUKU_VARIANTAI[$variantas];
    $zyme = isset($attr['href']) ? 'a' : 'button';

    return "<$zyme" . attr(suKlasemis($klases, $attr)) . '>' . htmlspecialchars($tekstas) . "</$zyme>";
}

const IKONOS_MYGTUKU_VARIANTAI = [
    'numatytas'   => 'border-slate-300 bg-white text-slate-600 enabled:hover:border-primary enabled:hover:text-primary-700',
    'aktyvus'     => 'border-primary bg-primary-50 text-primary-800',
    'pagrindinis' => 'border-primary bg-primary text-white enabled:hover:bg-primary-700 enabled:hover:border-primary-700',
    'pavojingas'  => 'border-slate-300 bg-white text-slate-600 enabled:hover:border-red-300 enabled:hover:bg-red-50 enabled:hover:text-red-600',
    'begarsis'    => 'border-transparent text-slate-400 enabled:hover:bg-slate-100 enabled:hover:text-slate-700',
];

// Fiksuoto dydžio (32×32) mygtukas tik su ikona. $etikete – ekrano skaitytuvams.
//   ikonosMygtukas('akis', 'Užsakymo detalės', ['data-atidaryti' => 'u12'])
//   ikonosMygtukas('trinti', 'Ištrinti', [], 'pavojingas')
function ikonosMygtukas(string $ikona, string $etikete, array $attr = [], string $variantas = 'numatytas'): string
{
    $klases = 'inline-flex h-8 w-8 shrink-0 items-center justify-center border transition-colors '
            . 'disabled:border-slate-200 disabled:bg-slate-50 disabled:text-slate-300 disabled:cursor-not-allowed '
            . FOKUSAS . ' ' . IKONOS_MYGTUKU_VARIANTAI[$variantas];
    $zyme = isset($attr['href']) ? 'a' : 'button';
    $attr += ['type' => $zyme === 'button' ? 'button' : null, 'aria-label' => $etikete];   // $attr gali perrašyti, pvz. type=submit

    return "<$zyme" . attr(suKlasemis($klases, $attr)) . '>' . ikona($ikona) . "</$zyme>";
}

// ---------------------------------------------------------------------------
// Formos laukai
// ---------------------------------------------------------------------------

function ivestiesKlases(bool $suKlaida = false): string
{
    return 'w-full border bg-white px-3 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 '
         . ($suKlaida ? 'border-red-400 focus:ring-red-400' : 'border-slate-300 focus:border-primary focus:ring-primary/30');
}

// Laukas su etikete, priedu (€, vnt.) ir klaidos tekstu.
//   laukas('kaina', 'Kaina', $v, ['klaida' => $klaidos['kaina'] ?? null, 'priedas' => '€', 'required' => true])
// Specialūs raktai: type, id, klaida, priedas. Visi kiti – <input> atributai.
function laukas(string $name, string $etikete, string $reiksme = '', array $p = []): string
{
    $klaida  = $p['klaida'] ?? null;
    $priedas = $p['priedas'] ?? null;
    $id      = $p['id'] ?? $name;
    unset($p['klaida'], $p['priedas'], $p['id']);

    $attr = ['id' => $id, 'name' => $name, 'value' => $reiksme] + $p + ['type' => 'text'];
    $attr['class'] = ivestiesKlases((bool)$klaida) . ($priedas ? ' pr-12' : '');

    $html = '<div>' . etikete($id, $etikete, !empty($p['required']))
          . '<div class="relative"><input' . attr($attr) . '>';
    if ($priedas) {
        $html .= '<span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-400">'
               . htmlspecialchars($priedas) . '</span>';
    }
    $html .= '</div>';
    if ($klaida) {
        $html .= '<p class="mt-1 text-sm text-red-600">' . htmlspecialchars($klaida) . '</p>';
    }
    return $html . '</div>';
}

// Išskleidžiamas sąrašas. $parinktys: reikšmė => tekstas
// $p['be_etiketes'] = true – etiketė nerodoma (lieka aria-label), pvz. rikiavimui šalia paieškos
// $p['klaida'] – klaidos tekstas po lauku
function pasirinkimas(string $name, string $etikete, array $parinktys, ?string $pasirinkta = null, array $p = []): string
{
    $id = $p['id'] ?? $name;
    $beEtiketes = !empty($p['be_etiketes']);
    $klaida = $p['klaida'] ?? null;
    unset($p['id'], $p['be_etiketes'], $p['klaida']);

    $attr = suKlasemis(ivestiesKlases((bool)$klaida), ['id' => $id, 'name' => $name, 'aria-label' => $beEtiketes ? $etikete : null] + $p);
    $html = '<select' . attr($attr) . '>';
    foreach ($parinktys as $reiksme => $tekstas) {
        $html .= '<option' . attr(['value' => $reiksme, 'selected' => (string)$reiksme === (string)$pasirinkta]) . '>'
               . htmlspecialchars($tekstas) . '</option>';
    }
    $html .= '</select>';
    if ($klaida) {
        $html .= '<p class="mt-1 text-sm text-red-600">' . htmlspecialchars($klaida) . '</p>';
    }

    return $beEtiketes ? $html : '<div>' . etikete($id, $etikete, !empty($p['required'])) . $html . '</div>';
}

// Išskleidžiamas sąrašas su paieška (įvedus tekstą parinktys filtruojamos). Elgesį valdo includes/sasaja.js.
// $parinktys: reikšmė => tekstas; '' reikšmė – „visi“ (jos tekstas tampa placeholder).
// $p: be_etiketes, pateikti (pasirinkus iškart siunčia formą), id, class
//   ieskomasPasirinkimas('tiekejas', 'Tiekėjas', ['' => 'Visi tiekėjai'] + $tiekejai, $id, ['pateikti' => true])
function ieskomasPasirinkimas(string $name, string $etikete, array $parinktys, ?string $pasirinkta = null, array $p = []): string
{
    $id = $p['id'] ?? $name;
    $tuscias = $parinktys[''] ?? '';
    $rodoma  = ($pasirinkta !== null && $pasirinkta !== '') ? ($parinktys[$pasirinkta] ?? '') : '';

    $laukas = '<input' . attr([
        'type' => 'text', 'id' => $id, 'value' => $rodoma, 'placeholder' => $tuscias ?: $etikete,
        'autocomplete' => 'off', 'role' => 'combobox', 'aria-expanded' => 'false', 'aria-controls' => "$id-sarasas",
        'aria-label' => !empty($p['be_etiketes']) ? $etikete : null,
        'class' => ivestiesKlases() . ' pr-8',
    ]) . '>';

    $sarasas = '<ul id="' . htmlspecialchars("$id-sarasas") . '" role="listbox" '
             . 'class="absolute left-0 right-0 top-full z-30 mt-px hidden max-h-64 overflow-auto border border-slate-300 bg-white text-sm shadow-lg">';
    foreach ($parinktys as $reiksme => $tekstas) {
        $sarasas .= '<li' . attr(['role' => 'option', 'data-reiksme' => $reiksme,
                                  'aria-selected' => (string)$reiksme === (string)$pasirinkta ? 'true' : 'false',
                                  'class' => 'cursor-pointer px-3 py-2 hover:bg-primary-50 aria-selected:font-medium aria-selected:text-primary-800']) . '>'
                  . htmlspecialchars($tekstas) . '</li>';
    }
    $sarasas .= '<li data-nera class="hidden px-3 py-2 text-slate-400">Nieko nerasta</li></ul>';

    $html = '<div' . attr(['class' => trim('relative ' . ($p['class'] ?? '')), 'data-ieskomas' => true, 'data-pateikti' => !empty($p['pateikti'])]) . '>'
          . '<input' . attr(['type' => 'hidden', 'name' => $name, 'value' => $pasirinkta ?? '']) . '>'
          . $laukas
          . '<svg xmlns="http://www.w3.org/2000/svg" class="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"/></svg>'
          . $sarasas . '</div>';

    return !empty($p['be_etiketes']) ? $html : '<div>' . etikete($id, $etikete) . $html . '</div>';
}

// Pasiūlymų sąrašas laukui (<input list="id">): naršyklė siūlo jau esamas reikšmes, bet leidžia įvesti ir naują
function pasiulymai(string $id, array $reiksmes): string
{
    $html = '<datalist id="' . htmlspecialchars($id) . '">';
    foreach ($reiksmes as $r) {
        $html .= '<option' . attr(['value' => $r]) . '>';
    }
    return $html . '</datalist>';
}

function etikete(string $id, string $tekstas, bool $privalomas = false): string
{
    return '<label for="' . htmlspecialchars($id) . '" class="mb-1 block text-sm font-medium text-slate-700">'
         . htmlspecialchars($tekstas) . ($privalomas ? ' <span class="text-red-500">*</span>' : '') . '</label>';
}

// Paieškos laukas be etiketės (placeholder tampa aria-label)
//   paieskosLaukas('modelis', $modelis, 'Modelis')
function paieskosLaukas(string $name, string $reiksme, string $placeholder, array $attr = []): string
{
    $attr = suKlasemis(ivestiesKlases(), $attr + ['type' => 'search', 'name' => $name, 'value' => $reiksme,
                                                  'placeholder' => $placeholder, 'aria-label' => $placeholder]);
    return '<input' . attr($attr) . '>';
}

// Paieškos juosta: laukas + mygtukas „Ieškoti“.
//   $paslepti – GET parametrai, kurie turi išlikti; $pries / $po – HTML prieš / po mygtuko „Ieškoti“
//   paieska($q, 'Ieškoti tiekėjo…')
function paieska(string $reiksme, string $placeholder, array $paslepti = [], string $pries = '', string $po = ''): string
{
    $html = '<form method="get" class="mb-6 flex flex-col gap-2 sm:flex-row">';
    foreach ($paslepti as $k => $v) {
        if ($v !== null && $v !== '') $html .= '<input' . attr(['type' => 'hidden', 'name' => $k, 'value' => $v]) . '>';
    }
    $html .= paieskosLaukas('q', $reiksme, $placeholder, ['class' => 'sm:flex-1'])
           . $pries
           . mygtukas('Ieškoti')
           . $po
           . '</form>';
    return $html;
}

// ---------------------------------------------------------------------------
// Būsenos, pranešimai
// ---------------------------------------------------------------------------

const ZENKLIUKU_SPALVOS = [
    'primary'   => 'bg-primary-100 text-primary-800',
    'geltona'   => 'bg-amber-100 text-amber-800',
    'zalia'     => 'bg-green-100 text-green-800',
    'pilka'     => 'bg-slate-200 text-slate-600',
    'violetine' => 'bg-violet-100 text-violet-800',
    'melyna'    => 'bg-sky-100 text-sky-800',
];

// Mažas spalvotas užrašas (būsena, prieiga)
function zenkliukas(string $tekstas, string $spalva = 'pilka'): string
{
    return '<span class="inline-block px-2 py-0.5 text-xs font-medium ' . (ZENKLIUKU_SPALVOS[$spalva] ?? ZENKLIUKU_SPALVOS['pilka']) . '">'
         . htmlspecialchars($tekstas) . '</span>';
}

// Užsakymo būsenos – vienintelė vieta, kur jos aprašytos.
// Raktas – reikšmė DB (uzsakymas.busena). Eilės tvarka = rikiavimo tvarka sąrašuose (busenuTvarkaSql()).
//   tekstas  – kaip rodoma vadybininkui
//   tiekejui – kaip rodoma tiekėjui (jam „Pateiktas“ yra „Naujas“)
const UZSAKYMO_BUSENOS = [
    'Pateiktas' => ['tekstas' => 'Pateiktas', 'tiekejui' => 'Naujas',    'spalva' => 'primary'],
    'Priimtas'  => ['tekstas' => 'Priimtas',  'tiekejui' => 'Priimtas',  'spalva' => 'geltona'],
    'Ivykdytas' => ['tekstas' => 'Įvykdytas', 'tiekejui' => 'Įvykdytas', 'spalva' => 'zalia'],
    'Atsauktas' => ['tekstas' => 'Atšauktas', 'tiekejui' => 'Atšauktas', 'spalva' => 'pilka'],
];

function busenosTekstas(string $busena, bool $tiekejui = false): string
{
    return UZSAKYMO_BUSENOS[$busena][$tiekejui ? 'tiekejui' : 'tekstas'] ?? $busena;
}

// Būsenos kaip parinktys filtrams: ['Pateiktas' => 'Pateiktas', …]
function busenuParinktys(bool $tiekejui = false): array
{
    $raktai = array_keys(UZSAKYMO_BUSENOS);
    return array_combine($raktai, array_map(fn($b) => busenosTekstas($b, $tiekejui), $raktai));
}

function busenosZenkliukas(string $busena, bool $tiekejui = false): string
{
    return zenkliukas(busenosTekstas($busena, $tiekejui), UZSAKYMO_BUSENOS[$busena]['spalva'] ?? 'pilka');
}

// Naudotojų rolės: raktas DB (naudotojas.tipas) => [tekstas, spalva]
const ROLES = [
    'Naudotojas'   => ['Naudotojas',   'pilka'],
    'Vadybininkas' => ['Vadybininkas', 'primary'],
    'Tiekejas'     => ['Tiekėjas',     'geltona'],
    'Direktorius'  => ['Direktorius',  'violetine'],
];

function rolesPavadinimas(?string $role): string
{
    return ROLES[$role][0] ?? ($role ?? '—');
}

function roleZenkliukas(?string $role): string
{
    return zenkliukas(rolesPavadinimas($role), ROLES[$role][1] ?? 'pilka');
}

// Pranešimo juosta. $tipas: sekme | klaida | ispejimas
function pranesimas(string $tekstas, string $tipas = 'sekme', string $klase = 'mb-6'): string
{
    $spalvos = [
        'sekme'     => 'bg-green-50 border-green-200 text-green-800',
        'klaida'    => 'bg-red-50 border-red-200 text-red-700',
        'ispejimas' => 'bg-amber-50 border-amber-200 text-amber-800',
    ];
    return '<div class="' . $klase . ' border px-4 py-3 text-sm ' . ($spalvos[$tipas] ?? $spalvos['sekme']) . '">'
         . htmlspecialchars($tekstas) . '</div>';
}

// Blokas, kai sąrašas tuščias. $html – jau paruoštas turinys (gali turėti nuorodą).
function tusciaBusena(string $html): string
{
    return '<div class="border border-dashed border-slate-300 bg-white p-10 text-center text-slate-500">' . $html . '</div>';
}

// Filtro mygtukas su skaičiumi (pvz. „Pateiktas 3“)
function filtras(string $tekstas, int $kiekis, string $href, bool $aktyvus): string
{
    $klases = 'inline-flex items-center gap-1.5 border px-3 py-1.5 text-sm transition-colors '
            . ($aktyvus ? 'border-primary bg-primary text-white' : 'border-slate-300 bg-white text-slate-600 hover:border-primary hover:text-primary-700');
    return '<a' . attr(['href' => $href, 'class' => $klases]) . '>' . htmlspecialchars($tekstas)
         . ' <span class="' . ($aktyvus ? 'text-white/70' : 'text-slate-400') . '">' . $kiekis . '</span></a>';
}

// Tekstinė nuoroda (el. paštas, tiekėjas)
function nuorodaTekstu(string $tekstas, string $href): string
{
    return '<a' . attr(['href' => $href, 'class' => 'text-primary-700 hover:underline']) . '>' . htmlspecialchars($tekstas) . '</a>';
}

// Balta kortelė su antrašte (diagramoms, santraukoms)
function kortele(string $pavadinimas, string $turinys, string $klase = ''): string
{
    return '<section class="border border-slate-200 bg-white ' . $klase . '">'
         . '<h2 class="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">' . htmlspecialchars($pavadinimas) . '</h2>'
         . '<div class="p-4">' . $turinys . '</div></section>';
}

// ---------------------------------------------------------------------------
// Lentelės
// ---------------------------------------------------------------------------

const LENTELES_REMAS = 'overflow-x-auto border border-slate-200 bg-white';
const LENTELE        = 'w-full text-sm';
const LENTELES_EILUTE = 'hover:bg-slate-50';

// <thead>. $stulpeliai: 'Pavadinimas' arba 'Kaina' => 'right' | 'center' | 'paslepta'
//   lentelesGalva(['Pavadinimas', 'Kaina' => 'right', 'Veiksmai' => 'paslepta'])
function lentelesGalva(array $stulpeliai, string $klase = ''): string
{
    $html = '<thead class="border-b border-slate-200 bg-slate-50 text-left text-slate-600 ' . $klase . '"><tr>';
    foreach ($stulpeliai as $k => $v) {
        [$tekstas, $lygiuoti] = is_int($k) ? [$v, ''] : [$k, $v];
        if ($lygiuoti === 'paslepta') {
            $html .= '<th class="px-4 py-3 w-12"><span class="sr-only">' . htmlspecialchars($tekstas) . '</span></th>';
        } else {
            $html .= '<th class="px-4 py-3 font-medium ' . ($lygiuoti ? "text-$lygiuoti" : '') . '">' . htmlspecialchars($tekstas) . '</th>';
        }
    }
    return $html . '</tr></thead>';
}

// ---------------------------------------------------------------------------
// Popup langai (<dialog>) – atidarymą/uždarymą valdo includes/sasaja.js
// ---------------------------------------------------------------------------

// Atidaro dialogą su antrašte ir uždarymo mygtuku. Uždaromas su dialogoPabaiga().
//   dialogoPradzia('u12', 'Užsakymas Nr. 12', ['plotis' => 'max-w-4xl', 'po' => busenosZenkliukas(...)])
// $p: plotis, po (HTML po pavadinimu), atidarytiIskart
function dialogoPradzia(string $id, string $pavadinimas, array $p = []): string
{
    $attr = [
        'id'    => $id,
        'class' => 'w-full ' . ($p['plotis'] ?? 'max-w-4xl') . ' p-0 shadow-xl backdrop:bg-slate-900/50',
        'data-atidaryti-iskart' => !empty($p['atidarytiIskart']),
    ];
    return '<dialog' . attr($attr) . '>'
         . '<div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4">'
         . '<div><h2 class="text-lg font-semibold text-slate-800">' . htmlspecialchars($pavadinimas) . '</h2>'
         . (isset($p['po']) ? '<div class="mt-1">' . $p['po'] . '</div>' : '') . '</div>'
         . ikonosMygtukas('uzdaryti', 'Uždaryti', ['data-uzdaryti' => true], 'begarsis')
         . '</div>';
}

function dialogoPabaiga(): string
{
    return '</dialog>';
}

// Apatinė juosta su mygtukais (dialoguose ir formose)
function veiksmuJuosta(string $mygtukai, string $kaire = ''): string
{
    return '<div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">'
         . '<div class="text-xs text-slate-500">' . $kaire . '</div>'
         . '<div class="flex flex-wrap justify-end gap-2">' . $mygtukai . '</div></div>';
}

// Pilka pastaba dialogo apačioje
function dialogoPastaba(string $tekstas, string $tipas = 'pilka'): string
{
    $klases = $tipas === 'ispejimas' ? 'bg-amber-50 border-amber-100 text-amber-700' : 'bg-slate-50 border-slate-200 text-slate-500';
    return '<p class="border-t px-6 py-3 text-xs ' . $klases . '">' . htmlspecialchars($tekstas) . '</p>';
}

// ---------------------------------------------------------------------------
// Kiekio keitimas (− [ 3 ] +)
// ---------------------------------------------------------------------------

// Laukas formoje su − / + mygtukais (juos valdo includes/sasaja.js)
function kiekioLaukas(string $name, int $reiksme, int $min, int $max): string
{
    $mygt = 'px-3 py-1 text-lg leading-none text-slate-600 hover:bg-slate-100';
    return '<div class="mx-auto flex w-fit items-center border border-slate-300 bg-white" data-kiekis>'
         . '<button type="button" data-zingsnis="-1" aria-label="Mažinti" class="' . $mygt . '">−</button>'
         . '<input' . attr(['type' => 'number', 'name' => $name, 'value' => $reiksme, 'min' => $min, 'max' => $max,
                            'class' => 'w-14 border-0 text-center tabular-nums focus:outline-none [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none']) . '>'
         . '<button type="button" data-zingsnis="1" aria-label="Didinti" class="' . $mygt . '">+</button>'
         . '</div>';
}

// ---------------------------------------------------------------------------
// Dalys: formos laukai, likutis, „Į krepšelį“
// ---------------------------------------------------------------------------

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

// Likutis sandėlyje. krepselis.js atima tai, kas jau įdėta į krepšelį.
function likutis(array $preke): string
{
    $kiekis = (int)$preke['kiekis'];
    $tekstas = $kiekis > 0 ? $kiekis . ' vnt.' : '<span class="text-red-600">Nėra</span>';
    return '<span data-likutis="' . (int)$preke['prekes_id'] . '" data-sandelyje="' . $kiekis . '">' . $tekstas . '</span>';
}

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
