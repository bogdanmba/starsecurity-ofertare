<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyDocument extends Model
{
    public const TIPURI = [
        'onrc' => 'Certificat constatator O.N.R.C.',
        'igpr' => 'Licență de funcționare I.G.P.R. (cu vize)',
        'rof_dispecerat' => 'Regulament de organizare și funcționare dispecerat',
        'ancom' => 'Licență ANCOM (frecvențe radio)',
        'experienta' => 'Dovadă de experiență similară',
        'altul' => 'Alt document',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['emis_la' => 'date', 'expira_la' => 'date'];
    }
}
