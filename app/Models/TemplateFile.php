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

    /** Documentele cu o condiție (un câmp al fișei) intră în pachet doar dacă acel câmp e completat. */
    public function seAplica(Tender $t): bool
    {
        return ! $this->conditie || ! in_array($t->field($this->conditie), [null, '', '0', 0], true);
    }

    public function set(): BelongsTo
    {
        return $this->belongsTo(TemplateSet::class, 'template_set_id');
    }
}
