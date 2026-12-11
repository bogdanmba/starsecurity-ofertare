<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateFile extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['campuri' => 'array', 'se_depune' => 'boolean'];
    }

    public function set(): BelongsTo
    {
        return $this->belongsTo(TemplateSet::class, 'template_set_id');
    }
}
