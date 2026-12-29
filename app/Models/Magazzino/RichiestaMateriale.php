<?php

namespace App\Models\Magazzino;

use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Richiesta di materiale di una persona della scuola. */
class RichiestaMateriale extends Model
{
    use Tracciabile;

    public const STATI = ['inviata' => 'In attesa', 'approvata' => 'Da consegnare', 'consegnata' => 'Consegnata', 'respinta' => 'Non approvata', 'annullata' => 'Annullata'];

    protected $table = 'magazzino_richieste';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'inviata'];

    protected function casts(): array
    {
        return ['decisa_il' => 'datetime', 'consegnata_il' => 'datetime'];
    }

    public function righe(): HasMany
    {
        return $this->hasMany(RigaRichiesta::class, 'richiesta_id');
    }

    public function movimenti(): HasMany
    {
        return $this->hasMany(Movimento::class, 'richiesta_id');
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decisore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decisa_da_id');
    }

    public function consegnataDa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consegnata_da_id');
    }

    /** Il gestore ha concesso meno di quanto chiesto. */
    public function inParte(): bool
    {
        return in_array($this->stato, ['approvata', 'consegnata'], true) && $this->righe->contains(fn ($r) => $r->approvati < $r->chiesti);
    }

    public function visibileA(User $u): bool
    {
        return $u->gestisceMagazzino() || ($u->usaMagazzino() && $this->autore_id === $u->id);
    }

    public function annullabileDa(User $u): bool
    {
        return $u->usaMagazzino() && $this->autore_id === $u->id && in_array($this->stato, ['inviata', 'approvata'], true);
    }
}
