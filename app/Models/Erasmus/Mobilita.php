<?php

namespace App\Models\Erasmus;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Una mobilità: dove, quando e chi. Dalla conferma chi parte risulta all'estero nel registro. */
class Mobilita extends Model
{
    use Tracciabile;

    /** tipo => nome, chi vi partecipa, giorni minimi e massimi di attività previsti dalla guida (null: nessun limite), costo organizzativo */
    public const TIPI = [
        'gruppo' => ['Mobilità di gruppo degli studenti', 'alunni', 2, 30, 'base'],
        'breve' => ['Mobilità individuale di uno studente, breve', 'alunni', 10, 29, 'medio'],
        'lunga' => ['Mobilità individuale di uno studente, lunga', 'alunni', 30, 365, 'lungo'],
        'affiancamento' => ['Job shadowing (affiancamento)', 'personale', 2, 60, 'medio'],
        'insegnamento' => ['Incarico di insegnamento o formazione', 'personale', 2, 365, 'medio'],
        'corso' => ['Corso o formazione strutturata', 'personale', 2, 10, 'base'],
        'visita' => ['Visita preparatoria', 'personale', null, null, null],
        'incontro' => ['Incontro di partenariato', 'tutti', null, null, null],
        'esperto' => ['Esperto invitato a scuola', 'esterni', 2, 60, 'base'],
        'tirocinante' => ['Docente in formazione accolto a scuola', 'esterni', 10, 365, 'base'],
        'accoglienza' => ['Accoglienza di studenti o personale stranieri', 'esterni', null, null, null],
    ];

    public const STATI = ['programmata' => 'Programmata', 'confermata' => 'Confermata', 'conclusa' => 'Conclusa', 'annullata' => 'Annullata'];

    protected $table = 'erasmus_mobilita';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'partenza' => Giorno::class, 'rientro' => Giorno::class, 'verde' => 'boolean', 'confermata_il' => 'datetime'];
    }

    public function progetto(): BelongsTo
    {
        return $this->belongsTo(Progetto::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function partecipanti(): HasMany
    {
        return $this->hasMany(Partecipante::class);
    }

    public function atti(): MorphMany
    {
        return $this->morphMany(Atto::class, 'soggetto');
    }

    public function documenti(): MorphMany
    {
        return $this->morphMany(Documento::class, 'soggetto')->latest('id');
    }

    /** Persone straniere che vengono qui: nessuno della scuola parte. */
    public function inArrivo(): bool
    {
        return self::TIPI[$this->tipo][1] === 'esterni';
    }

    public function getGiorniAttribute(): int
    {
        return (int) $this->dal->diffInDays($this->al) + 1;
    }

    /** Giorni di viaggio prima e dopo l'attività. */
    public function getGiorniViaggioAttribute(): int
    {
        return (int) $this->partenza->diffInDays($this->dal) + (int) $this->al->diffInDays($this->rientro);
    }

    public function getDoveAttribute(): string
    {
        return implode(', ', array_filter([$this->citta, config("erasmus.paesi.{$this->paese}.0")]));
    }

    public function getPeriodoAttribute(): string
    {
        return $this->dal->eq($this->al) ? $this->dal->format('d/m/Y') : $this->dal->format('d/m/Y').' - '.$this->al->format('d/m/Y');
    }

    /** Confermata o conclusa: chi parte è registrato all'estero. */
    public function valida(): bool
    {
        return in_array($this->stato, ['confermata', 'conclusa'], true);
    }

    public function accompagna(User $u): bool
    {
        return $this->partecipanti->contains(fn ($p) => $p->ruolo === 'accompagnatore' && $p->user_id === $u->id);
    }

    public function vede(User $u): bool
    {
        return $this->progetto->vede($u) || $this->partecipanti->contains('user_id', $u->id);
    }

    public function scopeVisibiliA(Builder $q, User $u): void
    {
        if (! $u->vedeErasmus()) {
            $q->where(fn ($w) => $w->whereHas('progetto', fn ($p) => $p->visibiliA($u))->orWhereHas('partecipanti', fn ($p) => $p->where('user_id', $u->id)));
        }
    }
}
