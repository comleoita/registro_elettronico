<?php

namespace App\Models\Corsi;

use App\Casts\Formattato;
use App\Models\Allegato;
use App\Models\Alunno;
use App\Models\Concerns\Tracciabile;
use App\Models\EventoAgenda;
use App\Models\Materiale;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Materiale, compito o quiz di un corso. */
class Elemento extends Model
{
    use Tracciabile;

    public const TIPI = ['materiale' => 'Materiale', 'compito' => 'Compito', 'quiz' => 'Quiz'];

    public const RISULTATI = ['subito' => 'Appena consegnato', 'scadenza' => 'Dopo la scadenza', 'mano' => 'Quando restituisco la valutazione'];

    public const QUIZ = ['durata' => null, 'tentativi' => 1, 'casuale' => true, 'risultati' => 'mano', 'corrette' => true];

    protected $table = 'corso_elementi';

    protected $guarded = ['id'];

    private ?Collection $assegnatari = null;

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'pubblicato_il' => 'datetime', 'annunciato_il' => 'datetime', 'scadenza' => 'datetime', 'per_tutti' => 'boolean', 'ritardi' => 'boolean', 'da_consegnare' => 'boolean', 'griglia' => 'array', 'quiz' => 'array'];
    }

    public function corso(): BelongsTo
    {
        return $this->belongsTo(Corso::class);
    }

    public function argomento(): BelongsTo
    {
        return $this->belongsTo(Argomento::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Materiale didattico già condiviso nel registro: si collega, non si copia. */
    public function materiale(): BelongsTo
    {
        return $this->belongsTo(Materiale::class);
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }

    public function destinatari(): HasMany
    {
        return $this->hasMany(Destinatario::class);
    }

    public function consegne(): HasMany
    {
        return $this->hasMany(Consegna::class);
    }

    public function domande(): HasMany
    {
        return $this->hasMany(Domanda::class)->orderBy('ordine')->orderBy('id');
    }

    public function tentativi(): HasMany
    {
        return $this->hasMany(Tentativo::class)->orderBy('numero');
    }

    public function eventi(): HasMany
    {
        return $this->hasMany(EventoAgenda::class);
    }

    // --- Stato

    public function pubblicato(): bool
    {
        return $this->pubblicato_il !== null && $this->pubblicato_il <= now();
    }

    public function programmato(): bool
    {
        return $this->pubblicato_il !== null && $this->pubblicato_il > now();
    }

    /** Compiti e quiz con una consegna da fare. */
    public function valutabile(): bool
    {
        return $this->tipo === 'quiz' || ($this->tipo === 'compito' && $this->da_consegnare);
    }

    public function scaduto(): bool
    {
        return $this->scadenza !== null && $this->scadenza < now();
    }

    /** Si può ancora consegnare. */
    public function aperto(): bool
    {
        return $this->valutabile() && $this->pubblicato() && $this->corso->scrivibile() && (! $this->scaduto() || $this->ritardi);
    }

    /** Impostazione del quiz, con il valore predefinito. */
    public function regola(string $nome): mixed
    {
        return ($this->quiz ?? [])[$nome] ?? self::QUIZ[$nome];
    }

    // --- Permessi

    public function destinatoA(Alunno $a): bool
    {
        return $this->per_tutti || $this->destinatari->contains('alunno_id', $a->id)
            || DB::table('corso_gruppo_alunno')->where('alunno_id', $a->id)->whereIn('gruppo_id', $this->destinatari->pluck('gruppo_id')->filter())->exists();
    }

    public function assegnatoA(Alunno $a): bool
    {
        return $this->pubblicato() && $this->corso->partecipa($a) && $this->destinatoA($a);
    }

    /** Le bozze le vedono solo i docenti del corso; una consegna individuale solo il suo destinatario. */
    public function vede(User $u): bool
    {
        return match (true) {
            $u->segreteria() || ! modulo('corsi') => false,
            $u->famiglia() => $u->alunniSeguiti()->contains(fn ($a) => $this->assegnatoA($a)),
            $this->corso->insegna($u) => true,
            default => $this->pubblicato() && $this->corso->vede($u),
        };
    }

    /** Studenti a cui è assegnato. */
    public function alunni(): Collection
    {
        if ($this->per_tutti) {
            return $this->corso->alunni();
        }

        return $this->assegnatari ??= (function () {
            $scelti = $this->destinatari->pluck('alunno_id')->concat(DB::table('corso_gruppo_alunno')->whereIn('gruppo_id', $this->destinatari->pluck('gruppo_id')->filter())->pluck('alunno_id'))->filter()->flip();

            return $this->corso->alunni()->filter(fn ($a) => $scelti->has($a->id))->values();
        })();
    }

    // --- Ricerche

    public function scopePubblicati(Builder $q): void
    {
        $q->whereNotNull('pubblicato_il')->where('pubblicato_il', '<=', now());
    }

    public function scopeDaConsegnare(Builder $q): void
    {
        $q->where(fn ($w) => $w->where('tipo', 'quiz')->orWhere(fn ($x) => $x->where('tipo', 'compito')->where('da_consegnare', true)));
    }

    /** Pubblicati e assegnati all'alunno; il corso va controllato a parte. */
    public function scopeAssegnatiA(Builder $q, Alunno $a): void
    {
        $q->pubblicati()->where(fn ($w) => $w->where('per_tutti', true)->orWhereHas('destinatari', fn ($d) => $d->where('alunno_id', $a->id)
            ->orWhereIn('gruppo_id', DB::table('corso_gruppo_alunno')->where('alunno_id', $a->id)->select('gruppo_id'))));
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at', 'annunciato_il']));
    }
}
