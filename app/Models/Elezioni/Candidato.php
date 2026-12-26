<?php

namespace App\Models\Elezioni;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Candidato extends Model
{
    public const STATI = ['invitato' => 'Deve accettare', 'accettata' => 'Ha accettato', 'rifiutata' => 'Ha rifiutato', 'presentata' => 'Da convalidare', 'ammessa' => 'Ammessa', 'esclusa' => 'Non ammessa'];

    public $timestamps = false;

    protected $table = 'elezioni_candidati';

    protected $guarded = ['id'];

    protected $with = ['elettore'];

    protected function casts(): array
    {
        return ['eletto' => 'boolean'];
    }

    public function elettore(): BelongsTo
    {
        return $this->belongsTo(Elettore::class);
    }

    public function lista(): BelongsTo
    {
        return $this->belongsTo(Lista::class);
    }

    public function collegio(): BelongsTo
    {
        return $this->belongsTo(Collegio::class);
    }

    public function getNomeAttribute(): string
    {
        return $this->elettore->nome;
    }
}
