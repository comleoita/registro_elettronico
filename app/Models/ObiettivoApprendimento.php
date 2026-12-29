<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Obiettivi di una disciplina in un anno di corso della primaria, dal curricolo della scuola. */
class ObiettivoApprendimento extends Model
{
    use Tracciabile;

    protected $table = 'obiettivi_apprendimento';

    protected $guarded = ['id'];

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    /** @return list<string> */
    public static function righe(?string $testo): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($r) => trim(preg_replace('/^\s*(?:[-•*–]|\d+[.)])\s+/u', '', $r)), preg_split('/\R/u', (string) $testo)))));
    }

    /** @return list<string> */
    public function del(bool $finale): array
    {
        return ($finale ? self::righe($this->finali) : []) ?: self::righe($this->intermedi);
    }
}
