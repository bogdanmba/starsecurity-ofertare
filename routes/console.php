<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Radar licitații: o verificare pe zi a licitatiipublice.ro (cere cron: `* * * * * php artisan schedule:run`).
Schedule::command('radar:verifica')
    ->dailyAt((string) config('ofertare.radar.ora', '07:00'))
    ->timezone('Europe/Bucharest')
    ->withoutOverlapping(60)
    ->when(fn () => (bool) config('ofertare.radar.activ'));
