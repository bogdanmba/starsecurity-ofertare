<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TemplateSet extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['documente_firma' => 'array'];
    }

    /** Rândurile din opis pentru documentele pe care le aduce firma (nu aplicația). */
    public const DOCUMENTE_FIRMA_IMPLICITE = [
        ['document' => 'Garanția de participare (dovada) – Formular 1 sau OP', 'sectiune' => 'Documente de calificare'],
        ['document' => 'DUAE – completat direct în S.E.A.P.', 'sectiune' => 'DUAE'],
        ['document' => 'Certificat constatator O.N.R.C.', 'sectiune' => 'Documente de calificare'],
        ['document' => 'Licența de funcționare I.G.P.R., cu vize valabile', 'sectiune' => 'Documente de ofertă tehnică'],
        ['document' => 'Regulamentul de organizare și funcționare a dispeceratului', 'sectiune' => 'Documente de ofertă tehnică'],
        ['document' => 'Licența ANCOM pentru frecvențe radio (dacă se folosesc stații)', 'sectiune' => 'Documente de ofertă tehnică'],
    ];

    public function documenteFirma(): array
    {
        return $this->documente_firma ?? self::DOCUMENTE_FIRMA_IMPLICITE;
    }

    public function tenders(): HasMany
    {
        return $this->hasMany(Tender::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(TemplateFile::class)->orderBy('ordine');
    }
}
