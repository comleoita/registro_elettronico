<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delibera extends Model
{
    use Protocollabile, Tracciabile;

    protected $table = 'delibere';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'approvata' => 'boolean'];
    }

    public function riunione(): BelongsTo
    {
        return $this->belongsTo(Riunione::class);
    }

    public function punto(): BelongsTo
    {
        return $this->belongsTo(PuntoRiunione::class);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at']));
    }
}
