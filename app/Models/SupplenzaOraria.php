<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplenzaOraria extends Model
{
    use Tracciabile;

    protected $table = 'supplenze_orarie';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'ora' => 'integer', 'automatica' => 'boolean', 'avvisato_il' => 'datetime'];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function cattedra(): BelongsTo
    {
        return $this->belongsTo(Cattedra::class);
    }

    /** Ora eccedente retribuita: chi copre non era a disposizione. */
    public function aPagamento(): bool
    {
        return $this->tipo === 'eccedente';
    }

    public function docenteAssente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function supplente(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }
}
