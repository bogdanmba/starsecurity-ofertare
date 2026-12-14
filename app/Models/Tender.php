<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tender extends Model
{
    public const STATUSURI = [
        'ciorna' => 'Ciornă',
        'extragere' => 'Extragere în curs',
        'de_aprobat' => 'De aprobat',
        'validata' => 'Validată',
        'depusa' => 'Depusă',
        'castigata' => 'Câștigată',
        'pierduta' => 'Pierdută',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fisa' => 'array',
            'continut' => 'array',
            'pret' => 'array',
            'verificari' => 'array',
            'ai_usage' => 'array',
            'test_asteptat' => 'array',
            'pret_unitar' => 'decimal:2',
            'pachet_generat_la' => 'datetime',
            'aprobat_la' => 'datetime',
        ];
    }

    public function files(): HasMany
    {
        return $this->hasMany(TenderFile::class);
    }

    public function aprobator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobat_de');
    }

    public function templateSet(): BelongsTo
    {
        return $this->belongsTo(TemplateSet::class);
    }

    /** Valoarea simplă a unui câmp din fișa procedurii. */
    public function field(string $key, mixed $default = null): mixed
    {
        $v = $this->fisa[$key]['value'] ?? null;

        return ($v === null || $v === '') ? $default : $v;
    }

    /** @return list<string> câmpurile critice încă neconfirmate de om */
    public function unconfirmedCritical(): array
    {
        return array_values(array_filter(
            config('ofertare.campuri_critice'),
            fn ($k) => ! ($this->fisa[$k]['confirmed'] ?? false)
        ));
    }
}
