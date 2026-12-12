<?php

namespace App\Http\Controllers\Ofertare;

use App\Http\Controllers\Controller;
use App\Jobs\VerificaRadar;
use App\Models\RadarLicitatie;
use App\Models\RadarVerificare;
use App\Services\Radar\Radar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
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
        if ($c = trim((string) $r->query('cauta'))) {
            $model = '%'.mb_strtolower($c).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(titlu) like ?', [$model])->orWhereRaw('lower(localizare) like ?', [$model]));
        }
        $baza = $q->orderByRaw('termen_limita is null')->orderBy('termen_limita')->orderByDesc('id')->limit(2000)->get();

        // Opțiunile filtrelor din antet, din lista vederii curente (înainte de filtrele pe coloane)
        $optiuni = [
            'judete' => $baza->flatMap(fn ($l) => self::judete($l->localizare))->unique()->sort(SORT_LOCALE_STRING)->values(),
            'proceduri' => $baza->pluck('tip_procedura')->filter()->unique()->sort()->values(),
        ];

        $f = $this->filtreColoane($r);
        $licitatii = $this->sorteaza($this->aplicaFiltre($baza, $f), $f['sortare'], $f['dir'])->take(500)->values();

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
            'filtre' => ['domeniu' => $r->query('domeniu'), 'cauta' => $r->query('cauta'), ...$f],
            'optiuni' => $optiuni,
            'total_vedere' => $baza->count(),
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

    public const SORTARI = ['termen', 'titlu', 'judet', 'valoare', 'procedura', 'documente', 'publicat'];

    /** Filtrele și sortarea din antetul tabelului, citite din adresă. */
    private function filtreColoane(Request $r): array
    {
        $data = fn (string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query($k)) ? $r->query($k) : null;
        $numar = fn (string $k) => is_numeric($r->query($k)) ? (float) $r->query($k) : null;
        $lista = fn (string $k) => array_values(array_filter(array_map('strval', (array) $r->query($k, [])), 'strlen'));
        $sortare = in_array($r->query('sortare'), self::SORTARI, true) ? $r->query('sortare') : 'termen';

        return [
            'termen_de' => $data('termen_de'),
            'termen_pana' => $data('termen_pana'),
            'titlu' => trim((string) $r->query('titlu')) ?: null,
            'judete' => $lista('judete'),
            'valoare_min' => $numar('valoare_min'),
            'valoare_max' => $numar('valoare_max'),
            'fara_valoare' => $r->query('fara_valoare', '1') !== '0',
            'proceduri' => $lista('proceduri'),
            'documente' => in_array($r->query('documente'), ['cu', 'fara'], true) ? $r->query('documente') : null,
            'publicat_de' => $data('publicat_de'),
            'publicat_pana' => $data('publicat_pana'),
            'sortare' => $sortare,
            'dir' => $r->query('dir') === 'desc' ? 'desc' : 'asc',
        ];
    }

    private function aplicaFiltre(Collection $l, array $f): Collection
    {
        $tz = 'Europe/Bucharest';
        $termen = fn (RadarLicitatie $x) => $x->termen_limita?->copy()->timezone($tz)->toDateString();

        return $l->filter(function (RadarLicitatie $x) use ($f, $termen) {
            if ($f['termen_de'] && (! $termen($x) || $termen($x) < $f['termen_de'])) {
                return false;
            }
            if ($f['termen_pana'] && (! $termen($x) || $termen($x) > $f['termen_pana'])) {
                return false;
            }
            if ($f['titlu'] && ! str_contains(self::norm($x->titlu), self::norm($f['titlu']))) {
                return false;
            }
            if ($f['judete'] && ! array_intersect(self::judete($x->localizare), $f['judete'])) {
                return false;
            }
            if ($f['valoare_min'] !== null || $f['valoare_max'] !== null) {
                $v = $x->valoare_estimata === null ? null : (float) $x->valoare_estimata;
                if ($v === null) {
                    return $f['fara_valoare'];
                }
                if (($f['valoare_min'] !== null && $v < $f['valoare_min']) || ($f['valoare_max'] !== null && $v > $f['valoare_max'])) {
                    return false;
                }
            }
            if ($f['proceduri'] && ! in_array($x->tip_procedura, $f['proceduri'], true)) {
                return false;
            }
            $nrDoc = count($x->documente ?? []);
            if (($f['documente'] === 'cu' && ! $nrDoc) || ($f['documente'] === 'fara' && $nrDoc)) {
                return false;
            }
            $pub = $x->data_publicare?->toDateString();
            if ($f['publicat_de'] && (! $pub || $pub < $f['publicat_de'])) {
                return false;
            }
            if ($f['publicat_pana'] && (! $pub || $pub > $f['publicat_pana'])) {
                return false;
            }

            return true;
        });
    }

    /** Sortare stabilă; valorile lipsă (fără termen, fără valoare…) stau mereu la final. */
    private function sorteaza(Collection $l, string $camp, string $dir): Collection
    {
        $cheie = fn (RadarLicitatie $x) => match ($camp) {
            'titlu' => self::norm($x->titlu),
            'judet' => $x->localizare ? self::norm($x->localizare) : null,
            'valoare' => $x->valoare_estimata === null ? null : (float) $x->valoare_estimata,
            'procedura' => $x->tip_procedura ? self::norm($x->tip_procedura) : null,
            'documente' => count($x->documente ?? []),
            'publicat' => $x->data_publicare?->timestamp,
            default => $x->termen_limita?->timestamp,
        };

        return $l->values()->map(fn ($x, $i) => [$x, $cheie($x), $i])
            ->sort(function ($a, $b) use ($dir) {
                if ($a[1] === null || $b[1] === null) {
                    return ($a[1] === null) <=> ($b[1] === null) ?: $a[2] <=> $b[2];
                }
                $c = $a[1] <=> $b[1];

                return ($dir === 'desc' ? -$c : $c) ?: $a[2] <=> $b[2];
            })
            ->map(fn ($p) => $p[0]);
    }

    /** „Bucuresti, Ilfov” → ['Bucuresti', 'Ilfov'] */
    private static function judete(?string $localizare): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $localizare))));
    }

    private static function norm(?string $s): string
    {
        return mb_strtolower(Str::ascii((string) $s));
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
