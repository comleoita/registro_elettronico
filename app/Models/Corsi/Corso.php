<?php

namespace App\Models\Corsi;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Attivita;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Concerns\PerGruppo;
use App\Models\Concerns\Tracciabile;
use App\Models\Iscrizione;
use App\Models\Materia;
use App\Models\User;
use App\Support\Valutazione;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Corso della classe virtuale.
 *
 * Quelli di cattedra nascono da soli, uno per classe, materia e gruppo: docenti e studenti non sono scritti da
 * nessuna parte, si ricavano ogni volta da cattedre, sostituzioni e iscrizioni. Quelli liberi hanno persone proprie.
 */
class Corso extends Model
{
    use PerGruppo, Tracciabile;

    protected $table = 'corsi';

    protected $guarded = ['id'];

    private ?Collection $iscritti = null;

    private ?Collection $insegnanti = null;

    protected function casts(): array
    {
        return ['commenti' => 'boolean', 'archiviato_il' => 'datetime', 'colore' => 'integer'];
    }

    public static function chiaveDi(Cattedra $c): string
    {
        return "$c->classe_id-$c->materia_id-".($c->gruppo_id ?? 0);
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    /** Attività extrascolastica da cui arrivano gli studenti di un corso libero. */
    public function attivita(): BelongsTo
    {
        return $this->belongsTo(Attivita::class);
    }

    /** Classi intere iscritte a un corso libero. */
    public function classi(): BelongsToMany
    {
        return $this->belongsToMany(Classe::class, 'corso_classi')->orderBy('anno')->orderBy('sezione');
    }

    public function persone(): HasMany
    {
        return $this->hasMany(Persona::class);
    }

    public function annunci(): HasMany
    {
        return $this->hasMany(Annuncio::class);
    }

    public function argomenti(): HasMany
    {
        return $this->hasMany(Argomento::class)->orderBy('ordine')->orderBy('id');
    }

    public function elementi(): HasMany
    {
        return $this->hasMany(Elemento::class)->orderBy('ordine')->orderBy('id');
    }

    public function gruppi(): HasMany
    {
        return $this->hasMany(Gruppo::class)->orderBy('nome');
    }

    public function libero(): bool
    {
        return $this->tipo === 'libero';
    }

    public function getNomeAttribute(): string
    {
        return $this->titolo ?: ($this->materia?->nome ?? 'Corso');
    }

    /** Classe o classi a cui è rivolto, da mostrare sotto il nome. */
    public function getSottotitoloAttribute(): string
    {
        return match (true) {
            ! $this->libero() => $this->classe->nome.($this->gruppo ? ' '.$this->gruppo->nome : ''),
            $this->classi->isNotEmpty() => $this->classi->pluck('nome')->join(', '),
            default => $this->attivita?->titolo ?? 'Corso libero',
        };
    }

    /** Tinta del riquadro, la stessa dell'orario per la stessa materia. */
    public function getTintaAttribute(): int
    {
        return $this->colore ?? (($this->materia_id ?? $this->id + 3) * 47) % 360;
    }

    // --- Anno

    /** Gli anni passati e i corsi archiviati si consultano soltanto. */
    public function scrivibile(): bool
    {
        return $this->archiviato_il === null && $this->anno_scolastico_id === anno_corrente()?->id;
    }

    /** Giorno a cui guardare per sapere chi c'è: oggi o, per un anno chiuso, l'ultimo giorno di lezione. */
    public function giorno(): string
    {
        return ($this->anno_scolastico_id === anno_corrente()?->id ? today() : $this->annoScolastico->fine)->format('Y-m-d');
    }

    // --- Persone

    /** Studenti del corso, in ordine alfabetico. */
    public function alunni(): Collection
    {
        return $this->iscritti ??= $this->caricaAlunni();
    }

    private function caricaAlunni(): Collection
    {
        $g = $this->giorno();
        if (! $this->libero()) {
            return $this->classe->alunniIl($g)->filter(fn ($a) => $this->riguarda($a, $this->classe))->values()->toBase();
        }
        $singoli = Alunno::whereIn('id', $this->persone()->whereNotNull('alunno_id')->select('alunno_id'))->orWhereIn('id', self::iscrittiAttivita([$this->attivita_id]))->get();

        return $this->classi->flatMap(fn ($c) => $c->alunniIl($g))->concat($singoli->filter(fn ($a) => $this->frequenta($a)))
            ->unique('id')->sortBy(fn ($a) => mb_strtolower($a->nominativo))->values()->toBase();
    }

    private static function iscrittiAttivita(array $ids): \Illuminate\Database\Query\Builder
    {
        return DB::table('attivita_alunno')->whereIn('attivita_id', array_filter($ids))->whereNull('ritirato_il')->select('alunno_id');
    }

    /** Vero se nell'anno del corso l'alunno è ancora iscritto alla scuola (o alla classe indicata). */
    private function frequenta(Alunno $a, ?array $classi = null): bool
    {
        $g = $this->giorno();

        return Iscrizione::where('alunno_id', $a->id)->where('dal', '<=', $g)->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $g))
            ->when($classi !== null, fn ($q) => $q->whereIn('classe_id', $classi), fn ($q) => $q->whereRelation('classe', 'anno_scolastico_id', $this->anno_scolastico_id))->exists();
    }

    public function partecipa(Alunno $a): bool
    {
        if ($this->iscritti !== null) {
            return $this->iscritti->contains('id', $a->id);
        }
        if (! $this->libero()) {
            return $this->frequenta($a, [$this->classe_id]) && $this->riguarda($a, $this->classe);
        }

        return $this->frequenta($a, $this->classi->pluck('id')->all())
            || (($this->persone->contains('alunno_id', $a->id) || self::iscrittiAttivita([$this->attivita_id])->where('alunno_id', $a->id)->exists()) && $this->frequenta($a));
    }

    /** Cattedre del corso valide nel suo giorno, con i supplenti. */
    private function cattedre(): Collection
    {
        $g = $this->giorno();

        return $this->libero() ? collect() : Cattedra::with(['docente.user', 'materia', 'sostituzioni' => fn ($q) => $q->valideIl($g), 'sostituzioni.supplente.user'])->where('classe_id', $this->classe_id)->valideIl($g)->get()
            ->filter(fn ($c) => $c->sostegno() || $this->materia?->tipo === 'civica' || ($c->materia_id === $this->materia_id && $c->gruppo_id === $this->gruppo_id))->values()->toBase();
    }

    /**
     * Docenti del corso, supplenti compresi. Il sostegno è segnato a parte: alle famiglie non si mostra,
     * perché direbbe che nella classe c'è un alunno seguito.
     *
     * @return Collection<int, object{user: User, sostegno: bool, supplente: bool}>
     */
    public function docenti(): Collection
    {
        return $this->insegnanti ??= ($this->libero()
            ? $this->persone()->with('user')->where('ruolo', 'docente')->get()->filter(fn ($p) => $p->user)->map(fn ($p) => (object) ['user' => $p->user, 'sostegno' => false, 'supplente' => false])
            : $this->cattedre()->flatMap(fn ($c) => collect([[$c->docente, false]])->concat($c->sostituzioni->map(fn ($s) => [$s->supplente, true]))
                ->filter(fn ($x) => $x[0]?->user)->map(fn ($x) => (object) ['user' => $x[0]->user, 'sostegno' => $c->sostegno(), 'supplente' => $x[1]])))
            ->sortBy('sostegno')->unique(fn ($d) => $d->user->id)->values()->toBase();
    }

    /** Dirigente e vicedirigenti: lavorano in tutti i corsi, con il loro nome. */
    public function dirigenti(): Collection
    {
        return once(fn () => User::whereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente])->where('attivo', true)->get()->sortBy(fn ($u) => [$u->dirigente() ? 0 : 1, $u->nominativo])->values()->toBase());
    }

    /** Lavora nel corso come un docente: i suoi docenti, e dirigente e vicedirigenti ovunque. */
    public function insegna(User $u): bool
    {
        return $u->dirigenza() || $this->suoDocente($u);
    }

    /** Docente del corso, anche contitolare o supplente nelle date della sostituzione. */
    public function suoDocente(User $u): bool
    {
        if ($this->libero()) {
            return $u->conduceCorsi() && $this->persone->contains(fn ($p) => $p->user_id === $u->id && $p->ruolo === 'docente');
        }
        if (! $u->insegnante()) {
            return false;
        }
        if ($this->anno_scolastico_id === anno_corrente()?->id) {
            return $u->cattedreAttive()->contains(fn ($c) => $c->classe_id === $this->classe_id && ($c->sostegno() || ($c->materia_id === $this->materia_id && $c->gruppo_id === $this->gruppo_id)));
        }

        return $this->docenti()->contains(fn ($d) => $d->user->id === $u->id);
    }

    public function gestisce(User $u): bool
    {
        return $this->scrivibile() && $this->insegna($u);
    }

    /** Apre il corso: docenti, dirigenza, studenti e genitori. La segreteria mai. */
    public function vede(User $u): bool
    {
        return match (true) {
            $u->segreteria() || ! modulo('corsi') => false,
            $u->famiglia() => $u->alunniSeguiti()->contains(fn ($a) => $this->partecipa($a)),
            default => $this->insegna($u) || ($this->libero() && $this->persone->contains('user_id', $u->id)),
        };
    }

    /** Chi può scrivere nella bacheca: mai i genitori, mai chi consulta soltanto. */
    public function commenta(User $u): bool
    {
        return $this->scrivibile() && $this->commenti && ! $u->genitore && $this->vede($u)
            && ($u->famiglia() || $this->insegna($u) || $this->persone->contains('user_id', $u->id));
    }

    /**
     * Persone del corso che si possono nominare con la chiocciola. Alle famiglie non si indica il docente di sostegno.
     *
     * @return Collection<int, object{user: ?int, nome: string}>
     */
    public function nominabili(User $u): Collection
    {
        return $this->docenti()->reject(fn ($d) => $d->sostegno && $u->famiglia())->pluck('user')
            ->concat($this->dirigenti())
            ->concat($this->persone()->with('user')->where('ruolo', 'partecipante')->get()->pluck('user')->filter())
            ->map(fn ($p) => (object) ['user' => $p->id, 'nome' => $p->nominativo])
            ->concat($this->alunni()->map(fn ($a) => (object) ['user' => $a->user_id, 'nome' => $a->nominativo]))
            ->reject(fn ($p) => $p->user === $u->id)->unique(fn ($p) => $p->user ?? $p->nome)->values();
    }

    /** Studenti seguiti dall'utente (sé stesso o i figli) che frequentano il corso. */
    public function alunniDi(User $u): Collection
    {
        return $u->alunniSeguiti()->filter(fn ($a) => $this->partecipa($a))->values();
    }

    // --- Voti

    /** Cattedra con cui il docente mette i voti nel registro; i corsi liberi non ne hanno. */
    public function cattedraVoti(User $u): ?Cattedra
    {
        return $this->libero() || ! $this->materia?->conVoto() ? null
            : $u->cattedreAttive()->first(fn ($c) => $c->classe_id === $this->classe_id && $c->materia_id === $this->materia_id && $c->gruppo_id === $this->gruppo_id);
    }

    public function ordine(): string
    {
        return ($this->classe ?? $this->classi->first())?->ordine ?? 'secondo_grado';
    }

    /** Valori ammessi: voti da 1 a 10 oppure giudizi, come nel registro. */
    public function scala(): array
    {
        return Valutazione::scala($this->ordine(), $this->materia?->tipo ?? 'ordinaria');
    }

    public function aGiudizio(): bool
    {
        return ! isset($this->scala()[1]);
    }

    /** Voto corrispondente a una parte del punteggio, da 0 a 1. */
    public function votoPer(float $parte): string
    {
        $v = max(1, min(10, round(40 * $parte) / 4));

        return $this->aGiudizio() ? (string) max(5, Valutazione::arrotonda($v)) : Valutazione::formatta($v);
    }

    // --- Ricerche

    /** Corsi in cui qualcuno ha già lavorato: quelli di cattedra nascono da soli e possono restare vuoti. */
    public function scopeConContenuti(Builder $q): void
    {
        $q->where(fn ($w) => $w->where('corsi.tipo', 'libero')->orWhereHas('elementi')->orWhereHas('annunci')->orWhereHas('argomenti')->orWhereHas('gruppi'));
    }

    /** Corsi che riguardano l'alunno nell'anno: quelli della classe, e i liberi per classe, attività o iscrizione singola. */
    public function scopeDellAlunno(Builder $q, Alunno $a, AnnoScolastico $anno): void
    {
        $g = ($anno->id === anno_corrente()?->id ? today() : $anno->fine)->format('Y-m-d');
        $iscrizione = Iscrizione::with('classe')->where('alunno_id', $a->id)->whereRelation('classe', 'anno_scolastico_id', $anno->id)
            ->where('dal', '<=', $g)->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $g))->orderByDesc('dal')->first();
        $q->where('anno_scolastico_id', $anno->id);
        if (! $iscrizione) {
            $q->whereRaw('1 = 0');

            return;
        }
        $q->where(fn ($w) => $w
            ->where(fn ($x) => $x->where('corsi.tipo', 'cattedra')->perAlunno($a, $iscrizione->classe))
            ->orWhere(fn ($x) => $x->where('corsi.tipo', 'libero')->where(fn ($y) => $y
                ->whereIn('id', DB::table('corso_classi')->where('classe_id', $iscrizione->classe_id)->select('corso_id'))
                ->orWhereIn('id', DB::table('corso_persone')->where('alunno_id', $a->id)->select('corso_id'))
                ->orWhereIn('attivita_id', DB::table('attivita_alunno')->where('alunno_id', $a->id)->whereNull('ritirato_il')->select('attivita_id')))));
    }
}
