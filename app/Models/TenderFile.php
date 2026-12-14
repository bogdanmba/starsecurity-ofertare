<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenderFile extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['text'];

    protected function casts(): array
    {
        return ['scanat' => 'boolean', 'ocr' => 'boolean'];
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    /** @return list<string> textul fiecărei pagini */
    public function pages(): array
    {
        return $this->text === null ? [] : explode("\f", $this->text);
    }
}
