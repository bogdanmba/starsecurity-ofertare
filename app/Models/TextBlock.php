<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TextBlock extends Model
{
    protected $table = 'text_blocks';

    protected $guarded = [];

    public const CATEGORII = [
        'amplasament' => 'Amplasament (2.1)',
        'vulnerabilitate' => 'Punct vulnerabil (2.2)',
        'obiectiv' => 'Obiectiv al serviciului (3)',
        'consemn' => 'Consemn de post (4.2)',
        'normare' => 'Program și normare (4.1)',
    ];

    /** Înlocuiește {camp} cu valoarea din licitație; câmpurile goale rămân {camp}, ca să se vadă ce lipsește. */
    public static function completeaza(string $text, array $valori): string
    {
        return preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/', fn ($m) => ($valori[$m[1]] ?? '') !== '' ? (string) $valori[$m[1]] : $m[0], $text);
    }
}
