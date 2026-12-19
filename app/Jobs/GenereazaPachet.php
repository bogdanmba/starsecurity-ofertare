<?php

namespace App\Jobs;

use App\Models\Tender;
use App\Models\User;
use App\Services\Ofertare\GeneratorPachet;
use App\Services\Ofertare\Verificari;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Pasul 5: completare documente, PDF, verificări, ZIP. Rezultat: „De aprobat”. */
class GenereazaPachet implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /** @param  int|null  $aprobatorId  dacă e setat, generarea e aprobarea: pachetul devine „Validată” */
    public function __construct(public Tender $tender, public ?int $aprobatorId = null) {}

    public function handle(GeneratorPachet $generator): void
    {
        @set_time_limit(0); // local rulează sincron, în cererea web; LibreOffice poate dura
        $t = $this->tender;
        $t->update(['etapa_lucru' => 'Încep generarea pachetului…', 'eroare' => null]);
        $generator->progres = fn (string $m) => $t->update(['etapa_lucru' => ($this->aprobatorId ? 'Aprobare: ' : '').$m]);
        $aprobator = $this->aprobatorId ? User::find($this->aprobatorId) : null;
        $acum = now('Europe/Bucharest');
        $r = $generator->genereaza(
            $t->fresh(['files', 'templateSet.files']),
            $aprobator ? $aprobator->name.' ('.$aprobator->email.')' : null,
        );
        $blocante = Verificari::areBlocante($r['verificari']);
        $t->update([
            'pachet_path' => $r['zip'],
            'pachet_generat_la' => $acum,
            'verificari' => $r['verificari'],
            // Cu erori blocante pachetul rămâne ciornă; fără ele merge la aprobare, iar la aprobare devine validat.
            'status' => $blocante ? 'ciorna' : ($aprobator ? 'validata' : 'de_aprobat'),
            'aprobat_de' => ! $blocante && $aprobator ? $aprobator->id : null,
            'aprobat_la' => ! $blocante && $aprobator ? $acum : null,
            'comentariu_respingere' => null,
            'etapa_lucru' => null,
        ]);
    }

    public function failed(Throwable $e): void
    {
        $this->tender->update(['etapa_lucru' => null, 'eroare' => $e->getMessage()]);
    }
}
