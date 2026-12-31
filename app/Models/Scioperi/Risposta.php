<?php

namespace App\Models\Scioperi;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Intenzione dichiarata da chi lavora a scuola. Cifrata e fuori dal registro delle attività. */
class Risposta extends Model
{
    public const SCELTE = ['aderisce' => 'Aderisco', 'non_aderisce' => 'Non aderisco', 'indeciso' => 'Non ho ancora deciso'];

    protected $table = 'sciopero_risposte';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scelta' => 'encrypted'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
