<?php

namespace App\Models\Elezioni;

use App\Models\AnnoScolastico;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Elezione di uno o più organi collegiali; ogni gruppo di elettori con i propri posti è un collegio. */
class Elezione extends Model
{
    use Protocollabile, Tracciabile;

    /** Fasi nell'ordine in cui si svolgono: quella attuale dipende anche dall'orologio. */
    public const FASI = ['bozza' => 'Prepara', 'candidature' => 'Prima del voto', 'voto' => 'Voto', 'da_scrutinare' => 'Scrutinio', 'scrutinata' => 'Proclamazione', 'proclamata' => 'Conclusa'];

    /** Documenti che si possono scrivere con un modello diverso da quello principale. */
    public const MODELLI = ['manifesto_elezione', 'manifesto_eletti', 'verbale_elezione', 'decreto_elezione'];

    protected $table = 'elezioni';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'bozza', 'suppletiva' => false, 'modo_voto' => 'entrambi'];

    protected $hidden = ['chiave_segreta'];

    protected function casts(): array
    {
        return ['modelli' => 'array', 'apre' => 'datetime', 'chiude' => 'datetime', 'liste_dal' => 'datetime', 'liste_fino' => 'datetime', 'indetta_il' => 'datetime', 'manifesto_il' => 'datetime', 'aperta_il' => 'datetime', 'scrutinata_il' => 'datetime', 'proclamata_il' => 'datetime', 'schede_eliminate_il' => 'datetime', 'suppletiva' => 'boolean', 'chiede_documento' => 'boolean', 'chiave_segreta' => 'encrypted', 'seggio' => 'array'];
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['chiave_pubblica', 'chiave_segreta', 'verbale', 'created_at', 'updated_at']));
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function collegi(): HasMany
    {
        return $this->hasMany(Collegio::class)->orderBy('id');
    }

    public function commissione(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'elezioni_commissione')->withPivot('ruolo')->orderByRaw("case elezioni_commissione.ruolo when 'presidente' then 0 when 'segretario' then 1 else 2 end")->orderBy('cognome');
    }

    public function fase(): string
    {
        return match (true) {
            $this->stato !== 'indetta' => $this->stato,
            now() < $this->apre => 'candidature',
            now() < $this->chiude => 'voto',
            default => 'da_scrutinare',
        };
    }

    public function getFaseNomeAttribute(): string
    {
        return ['bozza' => 'In preparazione', 'candidature' => $this->conListe() ? 'Candidature' : 'Indetta', 'voto' => 'Si vota', 'da_scrutinare' => 'Da scrutinare', 'scrutinata' => 'Da proclamare', 'proclamata' => 'Conclusa', 'annullata' => 'Annullata'][$this->fase()];
    }

    public function getOrganoAttribute(): string
    {
        return config("elezioni.tipi.{$this->tipo}.nome");
    }

    public function online(): bool
    {
        return $this->modo_voto !== 'scuola';
    }

    /** Vero se a scuola si allestisce il seggio. */
    public function conSeggio(): bool
    {
        return $this->modo_voto !== 'online';
    }

    /** Come si danno i codici a scuola; finché la commissione non sceglie si propone quanto usato l'ultima volta. @return array{codice: string, carta: int, stampa: bool} */
    public function opzioniSeggio(): array
    {
        return ($this->seggio ?? static::whereNotNull('seggio')->latest('id')->first()?->seggio ?? []) + config('elezioni.seggio');
    }

    /** Vero se servono candidature: liste o singole persone. */
    public function conListe(): bool
    {
        return $this->tipo !== 'classe';
    }

    public function raccoglieCandidature(): bool
    {
        return $this->conListe() && $this->fase() === 'candidature' && now() >= $this->liste_dal && now() < $this->liste_fino;
    }

    public function getPeriodoAttribute(): string
    {
        [$a, $b] = [$this->apre, $this->chiude];

        return $a->isSameDay($b)
            ? $a->translatedFormat('l j F Y').', dalle '.$a->format('H:i').' alle '.$b->format('H:i')
            : 'dalle '.$a->format('H:i').' di '.$a->translatedFormat('l j F').' alle '.$b->format('H:i').' di '.$b->translatedFormat('l j F Y');
    }

    /** Ricorsi contro i risultati: cinque giorni dalla pubblicazione (art. 46 O.M. 215/1991). */
    public function ricorsiFinoAl(): ?Carbon
    {
        return $this->proclamata_il?->copy()->addDays(5)->endOfDay();
    }

    public function commissario(User $u): bool
    {
        return $this->commissione->contains('id', $u->id);
    }

    /** Convalida le candidature e fa lo scrutinio. */
    public function conduce(User $u): bool
    {
        return $u->dirigenza() || $this->commissario($u);
    }

    /** L'utente può vedere la pagina: dirigenza, commissione, chi vota. */
    public function vede(User $u): bool
    {
        return $this->conduce($u) || ($this->indetta_il && $this->stato !== 'annullata' && Elettore::di($u)->whereIn('collegio_id', $this->collegi()->reorder()->select('id'))->exists());
    }

    public function scopeVisibiliA(Builder $q, User $u): void
    {
        if ($u->dirigenza()) {
            return;
        }
        $q->where(fn ($w) => $w->whereHas('commissione', fn ($c) => $c->where('users.id', $u->id))
            ->orWhere(fn ($x) => $x->whereNotNull('indetta_il')->where('stato', '!=', 'annullata')->whereHas('collegi.elettori', fn ($e) => $e->di($u))));
    }
}
