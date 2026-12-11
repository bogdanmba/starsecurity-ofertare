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
    $linie = $cheie.'='.(preg_match('/[\s#"]/', $valoare) ? '"'.addcslashes($valoare, '"\\').'"' : $valoare);
    if (preg_match('/^#?\s*'.preg_quote($cheie, '/').'=.*$/m', $env)) {
        $env = preg_replace('/^#?\s*'.preg_quote($cheie, '/').'=.*$/m', str_replace('$', '\$', $linie), $env, 1);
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
seteaza($env, 'QUEUE_CONNECTION', 'sync');   // local: fără worker separat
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

$pdftotext = 'pdftotext';
if ($win) {
    $gasit = trim((string) @shell_exec('where pdftotext 2>NUL'));
    $pdftotext = $gasit !== '' ? strtok($gasit, "\r\n") : 'pdftotext';
}
seteaza($env, 'OFERTARE_PDFTOTEXT', $pdftotext);

file_put_contents('.env', $env);

if (! preg_match('/^APP_KEY=base64:/m', $env)) {
    passthru(PHP_BINARY.' artisan key:generate --force');
}

$db = 'database'.DIRECTORY_SEPARATOR.'database.sqlite';
$nou = ! is_file($db);
if ($nou) {
    touch($db);
}
passthru(PHP_BINARY.' artisan config:clear');
passthru(PHP_BINARY.' artisan migrate --force');
if ($nou) {
    linie('');
    linie('=== Contul de autentificare (notează parola, apare o singură dată) ===');
    passthru(PHP_BINARY.' artisan db:seed --force');
    linie('Dacă pierzi parola: php artisan ofertare:utilizator ofertare@starsecurity.ro "Administrator ofertare"');
    linie('');
}
