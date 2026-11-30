<?php
// Bendras <head>: šriftas, spalvų tema, Tailwind nustatymai ir bendri skriptai.
// Naudojama header.php, prisijungti.php ir registracija.php.
//   $puslapioPavadinimas – lango pavadinimas
//   $suKrepseliu         – ar įkelti krepšelio skriptą (tik vadybininkui)

$base ??= '/lektuvu_dalys';
$versija = fn(string $failas) => filemtime(__DIR__ . '/' . $failas);   // naršyklė nekešuos senos versijos
?>
<!DOCTYPE html>
<html lang="lt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($puslapioPavadinimas ?? 'Pradžia') ?> – Lėktuvų dalys</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        // Projekto tema: Inter šriftas, pagrindinė spalva, fonas, jokių apvalintų kampų
        tailwind.config = {
            theme: {
                borderRadius: { none: '0', DEFAULT: '0', sm: '0', md: '0', lg: '0', xl: '0', '2xl': '0', '3xl': '0', full: '0' },
                extend: {
                    fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
                    colors: {
                        fonas: 'oklch(0.985 0.004 240)',
                        primary: {
                            50:  'oklch(0.97 0.02 40)',
                            100: 'oklch(0.94 0.045 40)',
                            200: 'oklch(0.88 0.08 40)',
                            300: 'oklch(0.80 0.12 40)',
                            400: 'oklch(0.71 0.16 40)',
                            500: 'oklch(0.66 0.18 40)',
                            600: 'oklch(0.62 0.19 40)',
                            DEFAULT: 'oklch(0.62 0.19 40)',
                            700: 'oklch(0.54 0.17 40)',
                            800: 'oklch(0.46 0.14 40)',
                            900: 'oklch(0.38 0.11 40)',
                        },
                    },
                },
            },
        };
    </script>
    <style>
        /* Naršyklės pačios apvalina kai kuriuos laukus (pvz. Safari search) */
        input, select, textarea, button, dialog { border-radius: 0; }
        input[type="search"] { -webkit-appearance: none; appearance: none; }
    </style>

    <script src="<?= $base ?>/includes/sasaja.js?v=<?= $versija('sasaja.js') ?>" defer></script>
    <?php if (!empty($suKrepseliu)): ?>
        <script src="<?= $base ?>/includes/krepselis.js?v=<?= $versija('krepselis.js') ?>" defer></script>
    <?php endif; ?>
</head>
