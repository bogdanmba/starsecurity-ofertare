<?php

// Verifică versiunea PHP și extensiile cerute (rulat de porneste.bat, fără ghilimele complicate în cmd).
if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    echo 'Ai nevoie de PHP 8.2 sau mai nou. Versiunea curenta: '.PHP_VERSION.PHP_EOL;
    exit(1);
}
$lipsa = array_filter(['zip', 'pdo_sqlite', 'mbstring', 'fileinfo', 'xml', 'dom', 'openssl'], fn ($e) => ! extension_loaded($e));
if ($lipsa) {
    echo 'Lipsesc extensiile PHP: '.implode(', ', $lipsa).PHP_EOL;
    echo 'Le activezi in php.ini (in Herd: PHP > Extensions), apoi pornesti din nou.'.PHP_EOL;
    exit(1);
}
echo 'PHP '.PHP_VERSION.' - OK'.PHP_EOL;
