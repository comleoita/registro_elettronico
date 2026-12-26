<?php

namespace App\Models\Protocollo;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Affidamento di un protocollo a una persona o a un ufficio. */
class Assegnazione extends Model
{
    public const PER = ['competenza' => 'Per competenza', 'conoscenza' => 'Per conoscenza'];

    protected $table = 'protocollo_assegnazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['presa_il' => 'datetime', 'conclusa_il' => 'datetime', 'tolta_il' => 'datetime'];
    }

    public function registrazione(): BelongsTo
    {
        return $this->belongsTo(Registrazione::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function presaDa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'presa_da');
    }

    public function scopeAperte(Builder $q): void
    {
        $q->whereNull('conclusa_il')->whereNull('tolta_il');
    }

    public function getChiAttribute(): string
    {
        return $this->user?->nominativo ?? 'Ufficio '.$this->ufficio;
    }

    /** Quelle degli uffici le può prendere in carico chi lavora al protocollo. */
    public function riguarda(User $u): bool
    {
        return $this->user_id ? $this->user_id === $u->id : $u->gestisceProtocollo();
    }
}
