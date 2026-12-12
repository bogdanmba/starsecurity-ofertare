<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RadarLicitatie extends Model
{
    protected $table = 'radar_licitatii';

    protected $guarded = [];

    public const STATUSURI = [
        'noua' => 'Nouă',
        'urmarita' => 'Urmărită',
        'ignorata' => 'Ignorată',
        'preluata' => 'Preluată în ofertare',
    ];

    protected function casts(): array
    {
        return [
            'valoare_estimata' => 'decimal:2',
            'data_publicare' => 'date',
            'termen_limita' => 'datetime',
            'termen_are_ora' => 'boolean',
            'documente' => 'array',
            'vazuta_la' => 'datetime',
            'gasita_la' => 'datetime',
            'ultima_verificare_la' => 'datetime',
        ];
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    /** Termenul nu a trecut încă (un termen fără oră e valabil toată ziua). */
    public function scopeActive(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('termen_limita')
            ->orWhere('termen_limita', '>=', now('Europe/Bucharest')->startOfDay()->utc()));
    }

    /** Alertele: licitații noi, încă active, pe care nu le-a văzut nimeni. */
    public function scopeNecitite(Builder $q): Builder
    {
        return $q->active()->whereNull('vazuta_la')->where('status', 'noua');
    }

    public function expirata(): bool
    {
        if (! $this->termen_limita) {
            return false;
        }
        $termen = $this->termen_are_ora ? $this->termen_limita : $this->termen_limita->copy()->timezone('Europe/Bucharest')->endOfDay();

        return $termen->isPast();
    }
}
