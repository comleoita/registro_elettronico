<?php

namespace App\Models\Erasmus;

use App\Casts\Giorno;
use App\Models\Alunno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Chi prende parte a una mobilità: studente, personale, accompagnatore o ospite straniero. */
class Partecipante extends Model
{
    use Tracciabile;

    public const RUOLI = ['partecipante' => 'Partecipante', 'accompagnatore' => 'Accompagnatore'];

    /** Dati scritti da chi parte: chiave => domanda. */
    public const VIAGGIO = ['emergenza_nome' => 'Persona da chiamare in caso di emergenza', 'emergenza_telefono' => 'Telefono per le emergenze', 'documento_tipo' => 'Documento valido per l\'espatrio', 'esigenze' => 'Allergie, cure, dieta o altre necessità'];

    protected $table = 'erasmus_partecipanti';

    protected $guarded = ['id'];

    protected $hidden = ['viaggio'];

    protected function casts(): array
    {
        return ['viaggio' => 'encrypted:array', 'documento_scade' => Giorno::class, 'rapporto_il' => Giorno::class, 'risposta_il' => 'datetime', 'minori_opportunita' => 'boolean', 'lingua' => 'boolean', 'tessera' => 'boolean', 'autorizzato' => 'boolean', 'immagini' => 'boolean', 'presente' => 'boolean', 'ore_fsl' => 'float'];
    }

    public function mobilita(): BelongsTo
    {
        return $this->belongsTo(Mobilita::class);
    }

    public function alunno(): BelongsTo
    {
        return $this->belongsTo(Alunno::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rispondente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'risposta_da');
    }

    public function atti(): MorphMany
    {
        return $this->morphMany(Atto::class, 'soggetto');
    }

    public function documenti(): MorphMany
    {
        return $this->morphMany(Documento::class, 'soggetto')->latest('id');
    }

    public function getNominativoAttribute(): string
    {
        return $this->alunno?->nominativo ?? $this->user?->nominativo ?? (string) $this->nome;
    }

    public function esterno(): bool
    {
        return ! $this->alunno_id && ! $this->user_id;
    }

    /** Chi risponde: per lo studente minorenne un genitore, altrimenti chi parte. */
    public function risponde(User $u): bool
    {
        return $this->alunno_id ? self::firma($u, $this->alunno) : $this->user_id === $u->id;
    }

    /** Vero se l'utente può decidere per lo studente: il genitore di un minorenne o lo studente maggiorenne. */
    public static function firma(User $u, Alunno $a): bool
    {
        return $a->maggiorenne() ? $a->user_id === $u->id : $u->genitore && $u->alunniSeguiti()->contains('id', $a->id);
    }

    public function suo(User $u): bool
    {
        return $this->user_id === $u->id || ($this->alunno_id && $u->famiglia() && $u->alunniSeguiti()->contains('id', $this->alunno_id));
    }

    /** Scheda completa: chi gestisce, la segreteria, il tutor, chi accompagna e l'interessato. */
    public function vede(User $u): bool
    {
        return $this->suo($u) || $this->mobilita->progetto->contabilita($u) || $this->tutor_id === $u->id || $this->mobilita->accompagna($u) || $this->riconosce($u);
    }

    /** Dati per il viaggio, che possono riguardare la salute: solo a chi servono. */
    public function vedeViaggio(User $u): bool
    {
        return $this->suo($u) || $this->mobilita->progetto->gestisce($u) || $this->tutor_id === $u->id || $this->mobilita->accompagna($u);
    }

    /** Il coordinatore scrive come il consiglio di classe riconosce l'esperienza. */
    public function riconosce(User $u): bool
    {
        return $this->alunno_id && $this->alunno->classe && $u->coordina($this->alunno->classe);
    }

    public function scopeDi(Builder $q, User $u): void
    {
        $q->where(fn ($w) => $w->where('user_id', $u->id)->when($u->famiglia(), fn ($x) => $x->orWhereIn('alunno_id', $u->alunniSeguiti()->pluck('id'))));
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['viaggio', 'minori_opportunita', 'created_at', 'updated_at'])) + (isset($dati['viaggio']) ? ['viaggio' => 'aggiornato'] : []);
    }
}
