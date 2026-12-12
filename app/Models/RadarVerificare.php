<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RadarVerificare extends Model
{
    protected $table = 'radar_verificari';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['pornita_la' => 'datetime', 'terminata_la' => 'datetime'];
    }
}
