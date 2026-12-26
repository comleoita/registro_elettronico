<?php

namespace App\Models\Protocollo;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Atto protocollato pubblicato all'Albo online o in Amministrazione trasparente. Non si elimina: si annulla. */
class Pubblicazione extends Model
{
    use Tracciabile;

    public const DOVE = ['albo' => 'Albo online', 'trasparenza' => 'Amministrazione trasparente'];

    protected $table = 'pubblicazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['documenti' => 'array', 'dal' => Giorno::class, 'al' => Giorno::class, 'annullata_il' => 'datetime'];
    }

    public function registrazione(): BelongsTo
    {
        return $this->belongsTo(Registrazione::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Collection<int, Documento> */
    public function file(): Collection
    {
        return $this->registrazione->documenti->whereIn('id', $this->documenti)->values();
    }

    public function scopeInCorso(Builder $q): void
    {
        $q->where('dal', '<=', today()->format('Y-m-d'))->where('al', '>=', today()->format('Y-m-d'));
    }

    public function scopeScadute(Builder $q): void
    {
        $q->where('al', '<', today()->format('Y-m-d'));
    }

    /** Alla scadenza la vede solo il personale (diritto all'oblio); in trasparenza un atto annullato sparisce subito. */
    public function vede(?User $u): bool
    {
        if ($u?->gestisceProtocollo()) {
            return true;
        }
        if ($this->dal > today() || $this->registrazione->eRiservata() || ($this->annullata_il && $this->dove === 'trasparenza')) {
            return false;
        }

        return $this->al >= today() || (bool) $u?->personale();
    }

    public function getNumeroAlboAttribute(): ?string
    {
        return $this->numero ? "{$this->numero}/{$this->anno}" : null;
    }

    public function getIndirizzoAttribute(): string
    {
        return $this->dove === 'albo' ? route('sito.albo', ['q' => $this->numero_albo]) : route('sito.trasparenza', Str::slug($this->voce));
    }

    public function getStatoAttribute(): string
    {
        return match (true) {
            $this->annullata_il !== null => 'Annullata', $this->dal > today() => 'In programma', $this->al < today() => 'Scaduta', default => 'In pubblicazione'
        };
    }
}
