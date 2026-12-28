<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Assemblea degli studenti, di classe o di istituto, chiesta dai rappresentanti (artt. 13 e 14 D.Lgs. 297/1994). */
class Assemblea extends Model
{
    use Protocollabile, Tracciabile;

    public const STATI = ['inviata' => 'In attesa', 'accolta' => 'Approvata', 'respinta' => 'Non approvata', 'annullata' => 'Annullata'];

    protected $table = 'assemblee';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => Giorno::class, 'ora' => 'integer', 'durata' => 'integer', 'docenti' => 'array', 'decisa_il' => 'datetime'];
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decisore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decisa_da_id');
    }

    /** Comunicazioni in agenda nate dall'approvazione. */
    public function eventi(): HasMany
    {
        return $this->hasMany(EventoAgenda::class);
    }

    public function getOraFineAttribute(): int
    {
        return $this->ora + $this->durata - 1;
    }

    public function getTitoloAttribute(): string
    {
        return $this->classe_id ? 'Assemblea di classe' : 'Assemblea di istituto';
    }

    public function getOrarioAttribute(): string
    {
        $ore = Plesso::oreDi($this->classe?->sede)->keyBy('numero');
        [$da, $a] = [$ore[$this->ora] ?? null, $ore[$this->ora_fine] ?? null];

        return ($this->durata > 1 ? "dalla {$this->ora}ª alla {$this->ora_fine}ª ora" : "{$this->ora}ª ora").($da && $a ? ' ('.substr($da->inizio, 0, 5).' - '.substr($a->fine, 0, 5).')' : '');
    }

    /** Impegnano già il mese: in attesa o approvate. */
    public function scopeValide(Builder $q): void
    {
        $q->whereIn('stato', ['inviata', 'accolta']);
    }

    /** Assemblee che l'utente può leggere: le proprie e quelle approvate delle sue classi; la scuola le vede tutte. */
    public function scopeVisibili(Builder $q, User $u): void
    {
        if ($u->gestione()) {
            return;
        }
        $classi = $u->famiglia() ? $u->alunniSeguiti()->map(fn ($a) => $a->classe?->id)->filter()->values() : $u->cattedreAttive()->pluck('classe_id')->merge($u->classiCoordinate()->pluck('id'))->unique()->values();
        $q->where(fn ($w) => $w->where('autore_id', $u->id)
            // I docenti vedono anche le richieste in attesa: sono loro ad aver dato il consenso.
            ->orWhere(fn ($x) => $x->where(fn ($s) => $s->where('stato', 'accolta')->orWhere(fn ($n) => $n->where('stato', 'annullata')->whereNotNull('decisa_il'))->when($u->personale(), fn ($p) => $p->orWhere('stato', 'inviata')))->where(fn ($y) => $y->whereNull('classe_id')->orWhereIn('classe_id', $classi))));
    }

    public function annullabile(User $u): bool
    {
        return in_array($this->stato, ['inviata', 'accolta'], true) && $this->data->gte(today()) && ($u->dirigenza() || $this->autore_id === $u->id);
    }
}
