<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyProfile extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['iban'];

    protected function casts(): array
    {
        return ['iban' => 'encrypted'];
    }

    public static function current(): self
    {
        return static::query()->firstOrFail();
    }

    /** Câmpurile firma_* folosite în șabloane. */
    public function templateValues(): array
    {
        return [
            'firma_denumire' => $this->denumire,
            'firma_cui' => $this->cui,
            'firma_orc' => $this->orc,
            'firma_sediu' => $this->sediu,
            'firma_reprezentant' => $this->reprezentant,
            'firma_functie' => $this->functie,
            'firma_iban' => $this->iban,
            'firma_banca' => $this->banca,
            'firma_email' => $this->email,
            'firma_telefon' => $this->telefon,
            'firma_caen' => $this->caen,
            'firma_licenta_igpr' => $this->licenta_igpr,
            'firma_licenta_ancom' => $this->licenta_ancom,
            'firma_prezentare' => $this->prezentare,
            'firma_acoperire' => $this->acoperire,
            'persoane_decizie' => $this->persoane_decizie,
        ];
    }
}
