<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/licitatii')->name('home');
Route::redirect('dashboard', '/licitatii')->name('dashboard');

require __DIR__.'/ofertare.php';

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
