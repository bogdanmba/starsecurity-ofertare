<?php

namespace App\Jobs;

use App\Services\Radar\Radar;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Verificarea Radarului pornită din interfață („Verifică acum”); rulează în coadă. */
class VerificaRadar implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function __construct(public string $declansataDe = 'utilizator') {}

    public function handle(Radar $radar): void
    {
        @set_time_limit(0);
        $radar->verifica($this->declansataDe);
    }
}
