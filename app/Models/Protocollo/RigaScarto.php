<?php

namespace App\Models\Protocollo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un protocollo dentro una proposta di scarto. */
class RigaScarto extends Model
{
    protected $table = 'protocollo_scarto_righe';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function scarto(): BelongsTo
    {
        return $this->belongsTo(Scarto::class);
    }

    public function registrazione(): BelongsTo
    {
        return $this->belongsTo(Registrazione::class);
    }

    public function scopeIncluse(Builder $q): void
    {
        $q->whereNull('esclusa');
    }
}
