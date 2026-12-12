<?php

namespace App\Console\Commands;

use App\Services\Radar\Radar;
use Illuminate\Console\Command;

/** Rulată zilnic de planificator (routes/console.php); se poate rula și manual. */
class RadarVerifica extends Command
{
    protected $signature = 'radar:verifica';

    protected $description = 'Caută licitații noi pe licitatiipublice.ro în domeniile urmărite';

    public function handle(Radar $radar): int
    {
        if (! config('ofertare.radar.activ')) {
            $this->warn('Radarul e dezactivat (OFERTARE_RADAR_ACTIV=false).');

            return self::SUCCESS;
        }
        $this->info('Domenii: '.collect(Radar::domenii())->map(fn ($d) => "{$d['id']} {$d['denumire']}")->implode(', '));
        $v = $radar->verifica('program');
        $this->info("Găsite: {$v->gasite}, noi: {$v->noi}, ignorate automat: {$v->ignorate_automat}.");
        if ($v->eroare) {
            $this->error($v->eroare);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
