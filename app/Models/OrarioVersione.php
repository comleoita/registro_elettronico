<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bozza di orario: si controlla, si ritocca e poi si pubblica. */
class OrarioVersione extends Model
{
    use Tracciabile;

    protected $table = 'orario_versioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['esito' => 'array', 'pubblicata_il' => 'datetime'];
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lezioni(): HasMany
    {
        return $this->hasMany(OrarioBozza::class, 'versione_id');
    }

    public function datiPerLog(array $dati): array
    {
        return array_intersect_key($dati, array_flip(['nome', 'pubblicata_il']));
    }
}
