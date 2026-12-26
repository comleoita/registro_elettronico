<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Copia di riserva di un testo, salvata prima di ogni modifica. */
class VersioneTesto extends Model
{
    protected $table = 'versioni_testo';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
