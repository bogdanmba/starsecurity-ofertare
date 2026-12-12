<?php

namespace App\Services\Radar;

use App\Models\RadarLicitatie;
use App\Models\RadarVerificare;
use App\Notifications\LicitatiiNoiRadar;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/** Verificarea zilnică: citește domeniile urmărite, salvează anunțurile noi și trimite alerta. */
class Radar
{
    public function __construct(private SursaLicitatiiPublice $sursa) {}

    /** @return list<array{id:int, denumire:string}> din setarea „radar.domenii” („33 Pază și protecție”) */
    public static function domenii(): array
    {
        $out = [];
        foreach ((array) config('ofertare.radar.domenii', []) as $d) {
            if (preg_match('/^\s*(\d+)\s*[-–:]?\s*(.*)$/u', (string) $d, $m)) {
                $out[] = ['id' => (int) $m[1], 'denumire' => trim($m[2]) ?: "Domeniul {$m[1]}"];
            }
        }

        return $out;
    }

    public function verifica(string $declansataDe = 'program'): RadarVerificare
    {
        $v = RadarVerificare::create(['pornita_la' => now(), 'declansata_de' => $declansataDe]);
        $noi = [];
        $gasite = 0;
        $ignorate = 0;
        $erori = [];

        foreach (self::domenii() as $domeniu) {
            try {
                $anunturi = $this->sursa->lista($domeniu['id']);
            } catch (Throwable $e) {
                $erori[] = "{$domeniu['denumire']}: {$e->getMessage()}";
                Log::warning('Radar: lista nu s-a putut citi', ['domeniu' => $domeniu, 'eroare' => $e->getMessage()]);

                continue;
            }
            foreach ($anunturi as $a) {
                $gasite++;
                $existenta = RadarLicitatie::query()->where('sursa', 'licitatiipublice')->where('cod_extern', $a['cod_extern'])->first();
                if ($existenta) {
                    $existenta->update(array_filter([
                        'localizare' => $a['localizare'] ?: null,
                        'valoare_estimata' => $a['valoare_estimata'] ?? null,
                        'moneda' => $a['moneda'] ?? null,
                        // termenul din listă n-are oră: îl folosim doar dacă s-a schimbat ziua (prelungire)
                        'termen_limita' => $this->termenNou($existenta, $a['termen_limita'] ?? null),
                    ], fn ($x) => $x !== null) + ['ultima_verificare_la' => now()]);

                    continue;
                }

                $date = $a;
                try {
                    $date = array_merge($a, $this->sursa->detalii($a['cod_extern']));
                } catch (Throwable $e) {
                    Log::info('Radar: fișa anunțului nu s-a putut citi', ['cod' => $a['cod_extern'], 'eroare' => $e->getMessage()]);
                }
                $motiv = $this->motivIgnorare($a['titlu'].' '.($date['titlu'] ?? ''));
                $rl = RadarLicitatie::create([
                    'sursa' => 'licitatiipublice',
                    'cod_extern' => $a['cod_extern'],
                    'titlu' => Str::limit($date['titlu'] ?: 'Anunț fără titlu', 250, ''),
                    'tip_procedura' => $date['tip_procedura'] ?? null,
                    'localizare' => $date['localizare'] ?: null,
                    'valoare_estimata' => $date['valoare_estimata'] ?? null,
                    'moneda' => $date['moneda'] ?? null,
                    'data_publicare' => $date['data_publicare'] ?? null,
                    'termen_limita' => isset($date['termen_limita']) ? $date['termen_limita']->utc() : null,
                    'termen_are_ora' => (bool) ($date['termen_are_ora'] ?? false),
                    'domeniu' => $domeniu['denumire'],
                    'documente' => $date['documente'] ?? [],
                    'url' => $this->sursa->url($a['cod_extern']),
                    'status' => $motiv ? 'ignorata' : 'noua',
                    'motiv_ignorare' => $motiv,
                    'vazuta_la' => $motiv ? now() : null,
                    'gasita_la' => now(),
                    'ultima_verificare_la' => now(),
                ]);
                $motiv ? $ignorate++ : $noi[] = $rl;
            }
        }

        $v->update([
            'terminata_la' => now(),
            'gasite' => $gasite,
            'noi' => count($noi),
            'ignorate_automat' => $ignorate,
            'eroare' => $erori ? implode("\n", $erori) : null,
        ]);

        if ($noi) {
            $this->trimiteEmail($noi);
        }

        return $v;
    }

    private function termenNou(RadarLicitatie $l, $termenLista): ?\DateTimeInterface
    {
        if (! $termenLista) {
            return null;
        }
        $vechi = $l->termen_limita?->copy()->timezone('Europe/Bucharest')->toDateString();

        return $vechi === $termenLista->toDateString() ? null : $termenLista->utc();
    }

    private function motivIgnorare(string $titlu): ?string
    {
        $t = Str::lower(Str::ascii($titlu));
        foreach ((array) config('ofertare.radar.cuvinte_excluse', []) as $cuvant) {
            $c = Str::lower(Str::ascii(trim((string) $cuvant)));
            if ($c !== '' && preg_match('/\b'.preg_quote($c, '/').'\b/u', $t)) {
                return "Titlul conține „{$cuvant}”";
            }
        }

        return null;
    }

    /** @param list<RadarLicitatie> $noi */
    private function trimiteEmail(array $noi): void
    {
        $adrese = array_values(array_filter(array_map('trim', explode(',', (string) config('ofertare.radar.email_alerta')))));
        if (! $adrese) {
            return;
        }
        try {
            Notification::route('mail', $adrese)->notify(new LicitatiiNoiRadar($noi));
        } catch (Throwable $e) {
            Log::warning('Radar: emailul de alertă nu s-a trimis', ['eroare' => $e->getMessage()]);
        }
    }
}
