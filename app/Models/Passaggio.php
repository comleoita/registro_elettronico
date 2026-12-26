<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dove andrà uno studente nel nuovo anno scolastico. */
class Passaggio extends Model
{
    public const ESITI = ['promosso' => 'Promosso', 'ripete' => 'Ripete l\'anno', 'esce' => 'Lascia la scuola', 'sospeso' => 'Giudizio sospeso', 'decidere' => 'Da decidere'];

    protected $table = 'passaggi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['manuale' => 'boolean'];
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function daClasse(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'da_classe_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** Manca ancora la destinazione: impedisce di attivare il nuovo anno. */
    public function incompleto(): bool
    {
        return $this->classe_id === null && $this->esito !== 'esce';
    }
}
