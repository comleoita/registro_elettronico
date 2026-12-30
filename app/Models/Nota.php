<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Nota extends Model
{
    use Protocollabile, Tracciabile;

    protected $table = 'note';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'solo_docenti' => 'boolean', 'annullata_il' => 'datetime'];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    /** Vuoto se l'annotazione riguarda tutta la classe o un singolo alunno. */
    public function gruppo(): BelongsTo
    {
        return $this->belongsTo(GruppoClasse::class, 'gruppo_id');
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
