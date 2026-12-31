<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use App\Models\Recuperi\InCorso;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ScrutinioVoto extends Model
{
    use Tracciabile;

    protected $table = 'scrutinio_voti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['non_classificato' => 'boolean', 'aiuto' => 'boolean', 'proposto' => 'integer', 'definitivo' => 'integer', 'voto_recupero' => 'integer'];
    }

    /** Insufficienza da recuperare: religione e attività alternativa non comportano sospensione del giudizio. */
    public function insufficiente(): bool
    {
        return $this->definitivo !== null && $this->definitivo < 6 && ! $this->materia->aGiudizio();
    }

    /** Segno per la sufficienza raggiunta con un lieve aiuto, per esempio da 5,6 a 6. */
    public function asterisco(): string
    {
        return $this->aiuto && $this->voto_recupero === null && ($this->definitivo ?? $this->proposto) === 6 && ! $this->materia->aGiudizio() ? '*' : '';
    }

    public function scrutinio(): BelongsTo
    {
        return $this->belongsTo(Scrutinio::class);
    }

    public function recuperoInCorso(): HasOne
    {
        return $this->hasOne(InCorso::class);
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
