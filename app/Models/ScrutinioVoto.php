<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScrutinioVoto extends Model
{
    use Tracciabile;

    protected $table = 'scrutinio_voti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['non_classificato' => 'boolean', 'proposto' => 'integer', 'definitivo' => 'integer', 'voto_recupero' => 'integer'];
    }

    /** Insufficienza da recuperare: religione e attività alternativa non comportano sospensione del giudizio. */
    public function insufficiente(): bool
    {
        return $this->definitivo !== null && $this->definitivo < 6 && ! $this->materia->aGiudizio();
    }

    public function scrutinio(): BelongsTo
    {
        return $this->belongsTo(Scrutinio::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }
}
