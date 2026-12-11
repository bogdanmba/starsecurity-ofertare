<?php

namespace App\Console\Commands;

use App\Jobs\ExtrageLicitatie;
use App\Jobs\GenereazaPachet;
use App\Models\TemplateSet;
use App\Models\Tender;
use App\Services\Ofertare\CalculatorPret;
use App\Services\Ofertare\IncarcareDocumentatie;
use App\Services\Ofertare\ValoriSablon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Rulează tot fluxul pe o documentație din linia de comandă, cronometrat:
 *   php artisan ofertare:test caiet.pdf fisa.pdf --pret=29.90 --confirma
 * Util în pilot pentru a măsura timpul și costul AI pe ofertă.
 */
class OfertareTest extends Command
{
    protected $signature = 'ofertare:test {fisiere* : PDF/DOCX/ZIP} {--pret= : preț unitar lei/oră fără TVA} {--confirma : marchează valorile critice ca verificate}';

    protected $description = 'Rulează fluxul complet (extragere, preț, generare) pe o documentație';

    public function handle(IncarcareDocumentatie $incarcare, CalculatorPret $calc, ValoriSablon $valori): int
    {
        $start = microtime(true);
        $t = Tender::create([
            'titlu' => 'Test '.now()->format('d.m.Y H:i'),
            'template_set_id' => TemplateSet::query()->where('slug', 'paza-umana-licitatie')->value('id'),
        ]);
        foreach ($this->argument('fisiere') as $f) {
            $incarcare->salveaza($t, $f, basename($f));
        }
        $this->info("Licitația #{$t->id}: ".$t->files()->count().' fișiere');

        ExtrageLicitatie::dispatchSync($t);
        $t->refresh();
        if ($t->eroare) {
            $this->error($t->eroare);

            return self::FAILURE;
        }
        $this->info(sprintf('Extragere: %.1f s, tokeni: %s', microtime(true) - $start, json_encode($t->ai_usage)));
        $this->table(['Câmp', 'Valoare', 'Sursa'], collect($t->fisa)->map(fn ($v, $k) => [$k, mb_strimwidth((string) $v['value'], 0, 70, '…'), ($v['doc'] ?? '').($v['page'] ? ' p.'.$v['page'] : '')])->values());

        if ($this->option('confirma')) {
            $fisa = $t->fisa;
            foreach ($fisa as $k => $_) {
                $fisa[$k]['confirmed'] = true;
            }
            $t->fisa = $fisa;
        }
        $c = $valori->cifre($t);
        $calcul = $calc->calculeaza([], $c['plafon_orar']);
        $this->line(sprintf('Plafon %s lei/oră · cost minim legal %s · cost complet %s · recomandat %s',
            $c['plafon_orar'] ?? '—', $calcul['cost_minim_legal'], $calcul['cost_complet'], $calcul['pret_recomandat']));
        $t->pret = ['parametri' => []];
        $t->pret_unitar = $this->option('pret') ?? $c['plafon_orar'];
        $t->save();

        GenereazaPachet::dispatchSync($t);
        $t->refresh();
        if ($t->eroare) {
            $this->error($t->eroare);

            return self::FAILURE;
        }
        foreach ($t->verificari as $v) {
            $this->line(sprintf('  [%s] %s %s', strtoupper($v['nivel']), $v['titlu'], $v['detaliu'] ? '– '.$v['detaliu'] : ''));
        }
        $this->info(sprintf('Pachet: %s (%.1f s total)', Storage::disk(config('ofertare.storage_disk'))->path($t->pachet_path), microtime(true) - $start));

        return self::SUCCESS;
    }
}
