<?php

namespace App\Models\Sito;

use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Persona a cui è affidato un minisito. */
class MinisitoPersona extends Model
{
    use Tracciabile;

    public const RUOLI = ['redattore' => 'Redattore', 'amministratore' => 'Amministratore'];

    protected $table = 'minisito_persone';

    protected $guarded = ['id'];

    public function minisito(): BelongsTo
    {
        return $this->belongsTo(Minisito::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
