<?php
// Bendra kiekvieno puslapio pradžia:
//   require __DIR__ . '/../includes/bootstrap.php';
//
// Kur kas yra:
//   config/db.php                    – prisijungimas prie DB ($pdo)
//   includes/auth.php                – sesija ir tikrintiRole()
//   includes/pagalbines.php          – bendros funkcijos: grizti(), transakcija(), likeReiksme(), eur() …
//   includes/komponentai.php         – HTML komponentai (mygtukai, laukai, lentelės, dialogai)
//   includes/duomenys/dalys.php      – dalių SQL: paieška, tiekėjo dalys, įrašymas
//   includes/duomenys/uzsakymai.php  – užsakymų SQL: pateikimas, būsenos, sąrašai, statistika
//   includes/duomenys/naudotojai.php – naudotojų SQL: prisijungimas, registracija, rolės, sąrašai

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/pagalbines.php';
require_once __DIR__ . '/komponentai.php';
require_once __DIR__ . '/duomenys/dalys.php';
require_once __DIR__ . '/duomenys/uzsakymai.php';
require_once __DIR__ . '/duomenys/naudotojai.php';
