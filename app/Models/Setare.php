<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setare extends Model
{
    protected $table = 'setari';

    protected $guarded = [];

    protected $primaryKey = 'cheie';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['valoare' => 'json'];
    }
}
