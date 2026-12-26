<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Partecipante extends Model
{
    use Tracciabile;

    protected $table = 'riunione_partecipanti';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['vota' => 'boolean', 'deve_firmare' => 'boolean', 'letta_il' => 'datetime', 'firmata_il' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function riunione(): BelongsTo
    {
        return $this->belongsTo(Riunione::class);
    }

    public function firme(): HasMany
    {
        return $this->hasMany(FirmaRiunione::class);
    }

    /** Tipo di firma richiesto a questa persona: quello indicato per lei, altrimenti quello della riunione. */
    public function tipoFirma(Riunione $r): string
    {
        return $this->firma_prevista ?? $r->firma;
    }

    public function presente(): bool
    {
        return $this->presenza === 'presente';
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['firma_immagine', 'letta_il']));
    }
}
