<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampPropriu extends Model
{
    protected $table = 'campuri_proprii';

    protected $guarded = [];

    public const TIPURI = ['text' => 'Text', 'numar' => 'Număr', 'suma' => 'Sumă (lei)', 'data' => 'Dată'];

    protected function casts(): array
    {
        return ['critic' => 'boolean'];
    }
}
