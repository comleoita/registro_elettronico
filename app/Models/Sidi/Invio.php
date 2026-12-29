<?php

namespace App\Models\Sidi;

use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** File preparato per il SIDI. Lo carica la segreteria e qui segna com'è andata. */
class Invio extends Model
{
    use Tracciabile;

    public const STATI = ['preparato' => 'Preparato', 'caricato' => 'Caricato sul SIDI', 'accettato' => 'Accettato', 'errori' => 'Accettato con errori', 'respinto' => 'Respinto'];

    protected $table = 'sidi_invii';

    protected $guarded = ['id'];

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
