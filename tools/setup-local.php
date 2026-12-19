<?php

/*
| Pregătește aplicația pentru rulare locală (Windows sau Linux), fără server de baze de date:
| .env cu SQLite, coadă sincronă, detectarea LibreOffice/pdftotext, migrare + cont inițial.
| Rulat de porneste.bat; se poate rula de mai multe ori fără să strice datele existente.
*/

chdir(dirname(__DIR__));
$win = PHP_OS_FAMILY === 'Windows';

function linie(string $s): void
{
    echo $s.PHP_EOL;
}

if (! is_file('.env')) {
    copy('.env.example', '.env');
    linie('Creat .env din .env.example');
}
$env = file_get_contents('.env');

function seteaza(string &$env, string $cheie, string $valoare): void
{
    // Căile Windows au „\” și spații: în .env le punem între ghilimele simple, unde „\” rămâne literal.
    if (preg_match('/[\s#"\\\\]/', $valoare)) {
        $valoare = "'".str_replace("'", '', $valoare)."'";
    }
    $linie = $cheie.'='.$valoare;
    $re = '/^#?\s*'.preg_quote($cheie, '/').'=.*$/m';
    if (preg_match($re, $env)) {
        // callback, ca „\” și „$” din valoare să nu fie interpretate de preg_replace
        $env = preg_replace_callback($re, fn () => $linie, $env, 1);
    } else {
        $env .= PHP_EOL.$linie;
    }
}

seteaza($env, 'APP_ENV', 'local');
seteaza($env, 'APP_URL', 'http://127.0.0.1:8000');
seteaza($env, 'DB_CONNECTION', 'sqlite');
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) {
    $env = preg_replace('/^'.$k.'=.*$/m', '# '.$k.'=', $env);
}
// Lucrările lungi (citirea documentelor, generarea) rulează în fereastra „lucrări în fundal” pornită de
// porneste.bat; așa pagina rămâne liberă și arată pe ce pas e lucrul.
seteaza($env, 'QUEUE_CONNECTION', 'database');
// o citire cu OCR poate dura câteva minute: lucrul nu trebuie reluat de coadă cât rulează
seteaza($env, 'DB_QUEUE_RETRY_AFTER', '7200');
seteaza($env, 'MAIL_MAILER', 'log');

// LibreOffice și pdftotext: căile obișnuite pe Windows
$soffice = 'soffice';
if ($win) {
    foreach (['C:\\Program Files\\LibreOffice\\program\\soffice.exe', 'C:\\Program Files (x86)\\LibreOffice\\program\\soffice.exe'] as $c) {
        if (is_file($c)) {
            $soffice = $c;
            break;
        }
    }
}
seteaza($env, 'OFERTARE_SOFFICE', $soffice);
linie($soffice === 'soffice' && $win
    ? 'LibreOffice nu a fost găsit: pachetul va conține doar DOCX (fără PDF). Instalează-l de pe libreoffice.org dacă vrei și PDF.'
    : "LibreOffice: $soffice");

// Poppler (pdftotext, pdftoppm): din PATH sau instalat cu tools\instaleaza-ocr.bat (winget)
$poppler = function (string $exe) use ($win): string {
    if (! $win) {
        return $exe;
    }
    $gasit = trim((string) @shell_exec('where '.$exe.' 2>NUL'));
    if ($gasit !== '') {
        return strtok($gasit, "\r\n");
    }
    $winget = getenv('LOCALAPPDATA').'\\Microsoft\\WinGet\\Packages';
    foreach (glob($winget.'\\oschwartz10612.Poppler*\\*\\Library\\bin\\'.$exe.'.exe') ?: [] as $c) {
        return $c;
    }

    return $exe;
};
$pdftotext = $poppler('pdftotext');
$pdftoppm = $poppler('pdftoppm');
seteaza($env, 'OFERTARE_PDFTOTEXT', $pdftotext);
seteaza($env, 'OFERTARE_PDFTOPPM', $pdftoppm);

// Tesseract (OCR pentru PDF-urile scanate); limba română vine cu aplicația (resources/tessdata)
$tesseract = 'tesseract';
if ($win) {
    foreach (['C:\\Program Files\\Tesseract-OCR\\tesseract.exe', getenv('LOCALAPPDATA').'\\Programs\\Tesseract-OCR\\tesseract.exe'] as $c) {
        if (is_file($c)) {
            $tesseract = $c;
            break;
        }
    }
}
seteaza($env, 'OFERTARE_TESSERACT', $tesseract);
$areOcr = ! $win || ($tesseract !== 'tesseract' && $pdftoppm !== 'pdftoppm');
linie($areOcr
    ? 'OCR pentru documente scanate: '.($win ? "Tesseract ($tesseract) + pdftoppm" : 'tesseract + pdftoppm din PATH')
    : 'OCR indisponibil: documentele scanate nu vor fi citite fără AI. Rulează tools\\instaleaza-ocr.bat o singură dată, apoi pornește din nou.');

file_put_contents('.env', $env);

if (! preg_match('/^APP_KEY=base64:/m', $env)) {
    passthru(PHP_BINARY.' artisan key:generate --force', $cod);
    if ($cod !== 0) {
        exit(1);
    }
}

$db = 'database'.DIRECTORY_SEPARATOR.'database.sqlite';
if (! is_file($db)) {
    touch($db);
}
passthru(PHP_BINARY.' artisan config:clear', $cod);
passthru(PHP_BINARY.' artisan migrate --force', $cod);
if ($cod !== 0) {
    linie('Migrarea bazei de date a eșuat (vezi mesajul de mai sus).');
    exit(1);
}
// Contul inițial se creează doar dacă baza nu are încă utilizatori (și după o pornire eșuată).
$pdo = new PDO('sqlite:'.realpath($db));
$nou = (int) $pdo->query('select count(*) from users')->fetchColumn() === 0;
if ($nou) {
    linie('');
    linie('=== Contul de autentificare (notează parola, apare o singură dată) ===');
    passthru(PHP_BINARY.' artisan db:seed --force');
    linie('Dacă pierzi parola: php artisan ofertare:utilizator ofertare@starsecurity.ro "Administrator ofertare"');
    linie('');
}
// Datele inițiale noi (ex. biblioteca de texte) se adaugă și în bazele existente; seederul nu suprascrie nimic.
passthru(PHP_BINARY.' artisan db:seed --class=OfertareSeeder --force');
