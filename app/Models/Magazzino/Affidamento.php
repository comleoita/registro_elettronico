<?php

namespace App\Models\Magazzino;

use App\Casts\Giorno;
use App\Models\Aula;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Consegna di uno o più beni a una persona, eventualmente come responsabile di un'aula o di un laboratorio. */
class Affidamento extends Model
{
    use Protocollabile, Tracciabile;

    protected $table = 'magazzino_affidamenti';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    public function righe(): HasMany
    {
        return $this->hasMany(BeneAffidato::class);
    }

    /** Nelle pagine dell'affidamento conta il numero del verbale di consegna, non quello delle riconsegne. */
    public function soloProtocolliDiConsegna(): self
    {
        return $this->setRelation('protocolli', $this->protocolli->where('tipo', 'verbale_affidamento')->values());
    }

    public function visibileA(User $u): bool
    {
        return $u->gestisceMagazzino() || ($u->usaMagazzino() && $this->user_id === $u->id);
    }

    /** Con almeno un bene ancora da restituire. */
    public function scopeAperti(Builder $q): void
    {
        $q->whereHas('righe', fn ($r) => $r->whereNotNull('aperto_id'));
    }

    /** Affidati a chi non lavora più a scuola: utenza chiusa, docente cessato o contratto finito. */
    public function scopeSenzaServizio(Builder $q): void
    {
        $q->where(fn ($w) => $w->whereNull('user_id')->orWhereHas('user', fn ($u) => $u->where('attivo', false)
            ->orWhereIn('ruolo', ['studente', 'genitore'])
            ->orWhere(fn ($x) => $x->where('ruolo', 'docente')->whereDoesntHave('docente', fn ($d) => $d->where('attivo', true)
                ->where(fn ($s) => $s->where('tempo_determinato', false)->orWhereHas('contratti', fn ($c) => $c->valideIl()))))));
    }
}
