<?php

namespace App\Models\Sito;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Messaggio lasciato da un visitatore del sito. Non si protocolla e si elimina da solo dopo i mesi scelti nel modulo. */
class MessaggioContatto extends Model
{
    protected $table = 'sito_messaggi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['gestito_il' => 'datetime'];
    }

    public function contatto(): BelongsTo
    {
        return $this->belongsTo(Contatto::class);
    }

    public function gestore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gestito_da');
    }

    public function vede(User $u): bool
    {
        return $u->personale() && Contatto::letti($u)->whereKey($this->contatto_id)->exists();
    }

    /** Indirizzo interno usato negli avvisi. */
    public function percorso(): string
    {
        return route('messaggi-sito.mostra', $this, false);
    }
}
