<?php

namespace App\Http\Controllers\Ofertare;

use App\Http\Controllers\Controller;
use App\Jobs\VerificaRadar;
use App\Models\RadarLicitatie;
use App\Models\RadarVerificare;
use App\Services\Radar\Radar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RadarController extends Controller
{
    public const VEDERI = [
        'active' => 'De analizat',
        'urmarite' => 'Urmărite',
        'ignorate' => 'Ignorate',
        'preluate' => 'Preluate',
        'expirate' => 'Expirate',
        'toate' => 'Toate',
    ];

    public function index(Request $r): Response
    {
        $vedere = array_key_exists($r->query('vedere'), self::VEDERI) ? $r->query('vedere') : 'active';
        $azi = now('Europe/Bucharest')->startOfDay()->utc();

        $q = RadarLicitatie::query();
        match ($vedere) {
            'active' => $q->active()->whereIn('status', ['noua', 'urmarita']),
            'urmarite' => $q->active()->where('status', 'urmarita'),
            'ignorate' => $q->where('status', 'ignorata'),
            'preluate' => $q->where('status', 'preluata'),
            'expirate' => $q->where('termen_limita', '<', $azi)->whereIn('status', ['noua', 'urmarita']),
            default => null,
        };
        if ($d = $r->query('domeniu')) {
            $q->where('domeniu', $d);
        }
        // Valoarea estimată, în lei. Anunțurile fără valoare publicată rămân în listă, dacă nu se cere altfel.
        $min = is_numeric($r->query('valoare_min')) ? (float) $r->query('valoare_min') : null;
        $max = is_numeric($r->query('valoare_max')) ? (float) $r->query('valoare_max') : null;
        $faraValoare = $r->query('fara_valoare', '1') !== '0';
        if ($min !== null || $max !== null) {
            $q->where(function ($w) use ($min, $max, $faraValoare) {
                $w->where(function ($v) use ($min, $max) {
                    $v->whereNotNull('valoare_estimata');
                    if ($min !== null) {
                        $v->where('valoare_estimata', '>=', $min);
                    }
                    if ($max !== null) {
                        $v->where('valoare_estimata', '<=', $max);
                    }
                });
                if ($faraValoare) {
                    $w->orWhereNull('valoare_estimata');
                }
            });
        }
        if ($c = trim((string) $r->query('cauta'))) {
            $model = '%'.mb_strtolower($c).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(titlu) like ?', [$model])->orWhereRaw('lower(localizare) like ?', [$model]));
        }
        // Sortare: după termen (implicit) sau după valoarea estimată; anunțurile fără valoare stau la final.
        $sortare = in_array($r->query('sortare'), ['valoare_asc', 'valoare_desc'], true) ? $r->query('sortare') : null;
        if ($sortare) {
            $q->orderByRaw('valoare_estimata is null')->orderBy('valoare_estimata', $sortare === 'valoare_asc' ? 'asc' : 'desc');
        }
        $licitatii = $q->orderByRaw('termen_limita is null')->orderBy('termen_limita')->orderByDesc('id')->limit(500)->get();

        // Alertele se consideră văzute când se deschide Radarul; rândurile rămân marcate „Nou” la această vizită.
        $necitite = RadarLicitatie::query()->necitite()->pluck('id')->all();
        if ($necitite) {
            RadarLicitatie::query()->whereIn('id', $necitite)->update(['vazuta_la' => now()]);
        }

        $ultima = RadarVerificare::query()->latest('id')->first();

        return Inertia::render('radar/Index', [
            'licitatii' => $licitatii->map(fn (RadarLicitatie $l) => $this->rand($l, in_array($l->id, $necitite, true))),
            'vedere' => $vedere,
            'vederi' => self::VEDERI,
            'filtre' => [
                'domeniu' => $r->query('domeniu'),
                'cauta' => $r->query('cauta'),
                'valoare_min' => $min,
                'valoare_max' => $max,
                'fara_valoare' => $faraValoare,
                'sortare' => $sortare,
            ],
            'domenii' => collect(Radar::domenii())->pluck('denumire'),
            'numar_noi' => count($necitite),
            'ultima_verificare' => $ultima ? [
                'cand' => $ultima->pornita_la->timezone('Europe/Bucharest')->format('d.m.Y H:i'),
                'in_curs' => $ultima->terminata_la === null && $ultima->pornita_la->gt(now()->subMinutes(15)),
                'gasite' => $ultima->gasite,
                'noi' => $ultima->noi,
                'ignorate_automat' => $ultima->ignorate_automat,
                'eroare' => $ultima->eroare,
                'automat' => $ultima->declansata_de === 'program',
            ] : null,
            'ora_verificare' => config('ofertare.radar.ora'),
            'activ' => (bool) config('ofertare.radar.activ'),
        ]);
    }

    public function verificaAcum(): RedirectResponse
    {
        VerificaRadar::dispatch('utilizator');

        return back()->with('success', 'Verificarea a pornit. Durează de obicei 1–2 minute; reîncarcă pagina ca să vezi rezultatul.');
    }

    public function actualizeaza(Request $r, RadarLicitatie $licitatie): RedirectResponse
    {
        $data = $r->validate(['status' => ['required', Rule::in(['noua', 'urmarita', 'ignorata'])]]);
        $licitatie->update([
            'status' => $data['status'],
            'motiv_ignorare' => $data['status'] === 'ignorata' ? 'Ignorată manual' : null,
            'vazuta_la' => $licitatie->vazuta_la ?? now(),
        ]);

        return back();
    }

    /** Deschide formularul de licitație nouă, legat de anunțul din Radar. */
    public function preia(RadarLicitatie $licitatie): RedirectResponse
    {
        if ($licitatie->tender_id) {
            return to_route('licitatii.show', $licitatie->tender_id);
        }

        return to_route('licitatii.create', ['radar' => $licitatie->id]);
    }

    private function rand(RadarLicitatie $l, bool $noua): array
    {
        $termen = $l->termen_limita?->copy()->timezone('Europe/Bucharest');
        $zile = $termen ? (int) now('Europe/Bucharest')->startOfDay()->diffInDays($termen->copy()->startOfDay(), false) : null;

        return [
            'id' => $l->id,
            'titlu' => $l->titlu,
            'url' => $l->url,
            'tip_procedura' => $l->tip_procedura,
            'localizare' => $l->localizare,
            'valoare' => $l->valoare_estimata !== null ? (float) $l->valoare_estimata : null,
            'moneda' => $l->moneda,
            'publicat' => $l->data_publicare?->format('d.m.Y'),
            'termen' => $termen?->format($l->termen_are_ora ? 'd.m.Y H:i' : 'd.m.Y'),
            'zile_ramase' => $zile,
            'expirata' => $l->expirata(),
            'domeniu' => $l->domeniu,
            'documente' => $l->documente ?? [],
            'status' => $l->status,
            'status_eticheta' => RadarLicitatie::STATUSURI[$l->status] ?? $l->status,
            'motiv_ignorare' => $l->motiv_ignorare,
            'noua' => $noua,
            'tender_id' => $l->tender_id,
            'gasita' => $l->gasita_la?->timezone('Europe/Bucharest')->format('d.m.Y'),
        ];
    }
}
