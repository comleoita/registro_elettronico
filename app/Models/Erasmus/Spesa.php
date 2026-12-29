<?php

namespace App\Models\Erasmus;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Spesa extends Model
{
    use Tracciabile;

    /** Le categorie di bilancio della guida al programma. */
    public const VOCI = ['organizzativo' => 'Supporto organizzativo', 'viaggio' => 'Viaggio', 'soggiorno' => 'Soggiorno', 'inclusione' => 'Inclusione', 'visita' => 'Visite preparatorie', 'corso' => 'Quote dei corsi', 'lingua' => 'Supporto linguistico', 'eccezionale' => 'Costi eccezionali', 'altro' => 'Altro'];

    protected $table = 'erasmus_spese';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'importo' => 'decimal:2'];
    }

    public function progetto(): BelongsTo
    {
        return $this->belongsTo(Progetto::class);
    }

    public function mobilita(): BelongsTo
    {
        return $this->belongsTo(Mobilita::class);
    }
}
