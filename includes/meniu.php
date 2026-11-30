<?php
// Kiekvienos rolės puslapiai – vienas sąrašas viršutiniam meniu (header.php) ir pradžios kortelėms (index.php).
// Rolė => [kelias nuo projekto šaknies => [pavadinimas, aprašymas]]

const MENIU = [
    'Vadybininkas' => [
        '/vadybininkas/tiekejai.php'           => ['Tiekėjai', 'Peržiūrėkite tiekėjų sąrašą ir jų siūlomas dalis.'],
        '/vadybininkas/daliu_paieska.php'      => ['Dalių paieška', 'Ieškokite dalių pagal pavadinimą ir palyginkite pasiūlymus.'],
        '/vadybininkas/pateikti_uzsakymai.php' => ['Mano užsakymai', 'Peržiūrėkite, redaguokite ar atšaukite pateiktus užsakymus.'],
    ],
    'Tiekejas' => [
        '/tiekejas/dalys.php'           => ['Mano dalys', 'Peržiūrėkite, redaguokite ar ištrinkite savo siūlomas dalis.'],
        '/tiekejas/prideti_dalis.php'   => ['Pridėti dalį', 'Pridėkite naują siūlomą dalį.'],
        '/tiekejas/gauti_uzsakymai.php' => ['Gauti užsakymai', 'Peržiūrėkite užsakymus ir keiskite jų būseną.'],
    ],
    'Direktorius' => [
        '/direktorius/naudotojai.php' => ['Naudotojai', 'Peržiūrėkite naudotojus ir keiskite jų teises.'],
        '/direktorius/statistika.php' => ['Statistika', 'Užsakymų statistika ir apžvalga.'],
    ],
];
