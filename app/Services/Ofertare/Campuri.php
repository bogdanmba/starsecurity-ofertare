<?php

namespace App\Services\Ofertare;

use App\Models\CampPropriu;
use App\Models\EtichetaExtragere;
use Illuminate\Support\Facades\Schema;

/**
 * Lista completă a câmpurilor fișei procedurii: cele predefinite plus câmpurile proprii ale firmei.
 * Toate pot fi folosite în șabloane ca ${cheie} și pot primi etichete de căutare pentru extragere.
 */
class Campuri
{
    /** Tipul câmpurilor predefinite (restul sunt text). */
    public const TIP_PREDEFINIT = [
        'valoare_estimata' => 'suma', 'garantie_participare' => 'suma',
        'ore_total' => 'numar', 'nr_posturi' => 'numar', 'durata_luni' => 'numar',
        'garantie_valabilitate_zile' => 'numar', 'garantie_buna_executie_pct' => 'numar',
        'valabilitate_oferta_zile' => 'numar', 'interventie_minute' => 'numar',
        'termen_depunere' => 'data', 'termen_clarificari' => 'data',
    ];

    /** @return array<string, array{descriere: string, tip: string, propriu: bool, implicit: ?string}> */
    public static function toate(): array
    {
        $r = [];
        foreach (ExtractorAI::CAMPURI as $k => $d) {
            $r[$k] = ['descriere' => $d, 'tip' => self::TIP_PREDEFINIT[$k] ?? 'text', 'propriu' => false, 'implicit' => null];
        }
        foreach (self::proprii() as $c) {
            $r[$c->cheie] = [
                'descriere' => $c->eticheta.($c->descriere ? ' – '.$c->descriere : ''),
                'tip' => $c->tip, 'propriu' => true, 'implicit' => $c->valoare_implicita,
            ];
        }

        return $r;
    }

    /** cheie => descriere, pentru interfață și pentru AI. */
    public static function descrieri(): array
    {
        return array_map(fn ($c) => $c['descriere'], self::toate());
    }

    public static function proprii()
    {
        try {
            return Schema::hasTable('campuri_proprii') ? CampPropriu::query()->orderBy('ordine')->orderBy('id')->get() : collect();
        } catch (\Throwable) {
            return collect();
        }
    }

    /** camp => [etichete] */
    public static function etichete(): array
    {
        try {
            return EtichetaExtragere::query()->orderBy('id')->get()->groupBy('camp')
                ->map(fn ($g) => $g->pluck('eticheta')->all())->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function cheieValida(string $cheie): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_]{1,40}$/', $cheie)
            && ! preg_match('/^(firma_|rand_|bloc_)/', $cheie);
    }
}
