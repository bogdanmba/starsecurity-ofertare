<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExperienceContract extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valoare' => 'decimal:2'];
    }
}
