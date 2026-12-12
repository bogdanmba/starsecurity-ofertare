<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegulaVerificare extends Model
{
    protected $table = 'reguli_verificare';

    protected $guarded = [];

    /** Cum TREBUIE să fie câmpul („trebuie să fie …”); verificarea se raportează când nu e așa. */
    public const OPERATORI = [
        'lipsa' => 'completat',
        'completat' => 'necompletat',
        '>=' => 'cel puțin',
        '<=' => 'cel mult',
        '>' => 'mai mare decât',
        '<' => 'mai mic decât',
        '=' => 'egal cu',
        '!=' => 'diferit de',
        'contine' => 'să conțină textul',
        'nu_contine' => 'să nu conțină textul',
        'zile_pana_la' => 'la cel puțin N zile de azi',
    ];

    protected function casts(): array
    {
        return ['activ' => 'boolean'];
    }
}
