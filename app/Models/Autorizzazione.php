<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Services\ApprovazioneUscite;
use App\Support\Segnaposto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Richiesta di autorizzazione per uscite, viaggi ed eventi. Dopo la pubblicazione il testo non cambia: le famiglie rispondono a quello che hanno letto. */
class Autorizzazione extends Model
{
    use Protocollabile, Tracciabile;

    public const TIPI = ['uscita' => 'Uscita didattica', 'visita' => 'Visita guidata', 'viaggio' => 'Viaggio di istruzione', 'conferenza' => 'Conferenza', 'evento' => 'Evento', 'attivita' => 'Attività'];

    public const ESITI = ['autorizzato' => 'Autorizzato', 'negato' => 'Non autorizzato', 'contrasto' => 'Genitori in disaccordo', 'manca' => 'Manca la risposta'];

    protected $table = 'autorizzazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class, 'scadenza' => Giorno::class, 'promemoria_il' => Giorno::class, 'testo' => Formattato::class, 'classi' => 'array', 'singoli' => 'array', 'costo' => 'decimal:2', 'pubblicata_il' => 'datetime', 'annullata_il' => 'datetime', 'inviata_il' => 'datetime', 'approvata_il' => 'datetime'];
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvatore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accompagnatori(): BelongsToMany
    {
        return $this->belongsToMany(Docente::class, 'autorizzazione_docente')->orderBy('cognome')->orderBy('nome');
    }

    public function alunni(): BelongsToMany
    {
        return $this->belongsToMany(Alunno::class, 'autorizzazione_alunno')->withPivot('classe_id')->orderBy('cognome')->orderBy('nome');
    }

    public function risposte(): HasMany
    {
        return $this->hasMany(RispostaAutorizzazione::class)->orderBy('id');
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }

    public function gestisce(User $u): bool
    {
        return $u->gestione() || ($this->autore_id === $u->id && $u->insegnante());
    }

    /** Accompagnatori e chi gestisce vedono tutti gli studenti. */
    public function vedeTutti(User $u): bool
    {
        return $this->gestisce($u) || ($u->insegnante() && $this->approvata_il && $this->accompagnatori->contains('id', $u->docente->id)) || ($this->inAttesa() && app(ApprovazioneUscite::class)->puoApprovare($u, $this));
    }

    /** I docenti della classe vedono l'elenco dei propri studenti. */
    public function vede(User $u): bool
    {
        return $this->vedeTutti($u) || ($u->insegnante() && $this->pubblicata_il && $this->classiVisibili($u)->isNotEmpty());
    }

    /** Classi coinvolte di cui l'utente può vedere le risposte. */
    public function classiVisibili(User $u): Collection
    {
        $mie = $u->cattedreAttive()->pluck('classe_id')->merge($u->classiCoordinate()->pluck('id'))->unique();

        return $this->alunni->pluck('pivot.classe_id')->unique()->intersect($mie)->values();
    }

    /** Vero per la famiglia di uno studente coinvolto. */
    public function riguarda(User $u): bool
    {
        return $this->pubblicata_il && $u->famiglia() && $this->studentiDi($u)->isNotEmpty();
    }

    public function studentiDi(User $u): Collection
    {
        return $this->alunni->whereIn('id', $u->alunniSeguiti()->pluck('id'))->values();
    }

    public function scopeVisibiliA(Builder $q, User $u): void
    {
        if ($u->gestione()) {
            return;
        }
        if ($u->famiglia()) {
            $q->whereNotNull('pubblicata_il')->whereHas('alunni', fn ($w) => $w->whereIn('alunni.id', $u->alunniSeguiti()->pluck('id')));

            return;
        }
        $classi = $u->cattedreAttive()->pluck('classe_id')->merge($u->classiCoordinate()->pluck('id'))->unique();
        $q->where(fn ($w) => $w->where('autore_id', $u->id)->orWhere(fn ($x) => $x->whereNotNull('approvata_il')->whereHas('accompagnatori', fn ($d) => $d->where('docenti.id', $u->docente?->id ?? 0)))
            ->orWhere(fn ($x) => $x->daApprovare()->where('approva', 'coordinatore')->whereExists(fn ($e) => $e->selectRaw('1')->from('autorizzazione_alunno')->whereColumn('autorizzazione_id', 'autorizzazioni.id')->whereIn('classe_id', $u->classiCoordinate()->pluck('id'))))
            ->orWhere(fn ($x) => $x->whereNotNull('pubblicata_il')->whereExists(fn ($e) => $e->selectRaw('1')->from('autorizzazione_alunno')->whereColumn('autorizzazione_id', 'autorizzazioni.id')->whereIn('classe_id', $classi))));
    }

    /** In attesa di una decisione. */
    public function scopeDaApprovare(Builder $q): void
    {
        $q->whereNotNull('inviata_il')->whereNull('approvata_il')->whereNull('annullata_il');
    }

    public function inAttesa(): bool
    {
        return $this->inviata_il && ! $this->approvata_il && ! $this->annullata_il;
    }

    /** Pubblicate, non annullate e ancora entro il termine. */
    public function scopeAperte(Builder $q): void
    {
        $q->whereNotNull('pubblicata_il')->whereNull('annullata_il')->where('scadenza', '>=', today()->format('Y-m-d'));
    }

    public function aperta(): bool
    {
        return $this->pubblicata_il && ! $this->annullata_il && $this->scadenza >= today();
    }

    /** Risponde lo studente, se maggiorenne, altrimenti un genitore. */
    public static function puoFirmare(User $u, Alunno $a): bool
    {
        return $a->maggiorenne() ? $a->user_id === $u->id : $u->genitore && $u->alunniSeguiti()->contains('id', $a->id);
    }

    /**
     * Regola prudente: basta il consenso di un genitore, ma il diniego dell'altro lo sospende finché non si chiariscono.
     * Per ogni persona vale l'ultima risposta; se lo studente ha risposto da maggiorenne, vale solo la sua.
     * Il modulo su carta, controllato dalla scuola, sostituisce le risposte precedenti.
     *
     * @param  Collection<int, RispostaAutorizzazione>  $risposte  in ordine di arrivo
     */
    public static function esito(Collection $risposte): string
    {
        $risposte = $risposte->toBase()->values(); // la raccolta dei modelli cercherebbe per id
        $carta = $risposte->keys()->filter(fn ($i) => $risposte[$i]->come === 'carta')->last();
        $ultime = $risposte->slice($carta ?? 0)->keyBy(fn ($r) => $r->come === 'genitore' ? 'g'.$r->user_id : $r->come);
        if ($ultime->has('studente')) {
            $ultime = $ultime->only('studente');
        }

        return match (true) {
            $ultime->isEmpty() => 'manca',
            $ultime->every('esito', true) => 'autorizzato',
            $ultime->every('esito', false) => 'negato',
            default => 'contrasto',
        };
    }

    /** @return Collection<int, string> esito per ogni studente coinvolto */
    public function esiti(): Collection
    {
        $risposte = $this->risposte->groupBy('alunno_id');

        return $this->alunni->mapWithKeys(fn ($a) => [$a->id => self::esito($risposte[$a->id] ?? collect())]);
    }

    /** Chi deve ancora rispondere, con gli utenti da avvisare. */
    public function destinatariMancanti(): Collection
    {
        $mancano = $this->esiti()->filter(fn ($e) => $e === 'manca')->keys();

        return self::firmatari($this->alunni->whereIn('id', $mancano));
    }

    public static function firmatari(Collection $alunni): Collection
    {
        $alunni = new \Illuminate\Database\Eloquent\Collection($alunni->all());
        $alunni->load(['user', 'genitori.user']);

        return $alunni->flatMap(fn ($a) => $a->maggiorenne() ? [$a->user] : $a->genitori->pluck('user'))->filter()->where('attivo', true)->unique('id')->values();
    }

    /**
     * Aggiorna gli studenti dalle classi e dai singoli scelti.
     *
     * @return list<int> studenti aggiunti
     */
    public function componi(bool $togli = true): array
    {
        $elenco = [];
        foreach (Classe::whereIn('id', $this->classi)->get() as $c) {
            foreach ($c->alunniIl()->pluck('id') as $id) {
                $elenco[$id] ??= $c->id;
            }
        }
        foreach (Alunno::with('iscrizioneCorrente.classe')->whereIn('id', $this->singoli)->get() as $a) {
            $elenco[$a->id] ??= $a->classe?->id;
        }
        $presenti = DB::table('autorizzazione_alunno')->where('autorizzazione_id', $this->id)->pluck('alunno_id')->flip()->all();
        if ($togli) {
            foreach (array_chunk(array_keys(array_diff_key($presenti, $elenco)), 500) as $ids) {
                DB::table('autorizzazione_alunno')->where('autorizzazione_id', $this->id)->whereIn('alunno_id', $ids)->delete();
            }
        }
        $nuovi = array_diff_key($elenco, $presenti);
        foreach (array_chunk($nuovi, 200, true) as $blocco) {
            DB::table('autorizzazione_alunno')->insert(array_map(fn ($id, $classe) => ['autorizzazione_id' => $this->id, 'alunno_id' => $id, 'classe_id' => $classe], array_keys($blocco), $blocco));
        }
        $this->unsetRelation('alunni');

        return array_keys($nuovi);
    }

    /** Ore di lezione occupate dall'iniziativa in un giorno compreso nel periodo. */
    public function copreOra(int $ora): bool
    {
        if (! $this->al->eq($this->dal) || (! $this->inizio && ! $this->fine)) {
            return true;
        }
        $o = once(fn () => OraLezione::get()->keyBy('numero'))->get($ora);

        return ! $o || ($o->inizio < ($this->fine ?: '24:00') && $o->fine > ($this->inizio ?: '00:00'));
    }

    public function getStatoAttribute(): string
    {
        return match (true) {
            $this->annullata_il !== null => 'Annullata',
            $this->inAttesa() => 'In attesa di approvazione',
            $this->approvata_il && ! $this->pubblicata_il => 'Approvata, da avviare',
            ! $this->pubblicata_il => $this->motivo_rifiuto ? 'Non approvata' : 'Bozza',
            $this->al < today() => 'Svolta',
            $this->scadenza < today() => 'Termine scaduto',
            default => 'Aperta',
        };
    }

    public function getPeriodoAttribute(): string
    {
        return $this->al->eq($this->dal) ? $this->dal->format('d/m/Y') : 'dal '.$this->dal->format('d/m/Y').' al '.$this->al->format('d/m/Y');
    }

    public function getOrarioAttribute(): string
    {
        return $this->inizio ? 'dalle '.$this->inizio.($this->fine ? ' alle '.$this->fine : '') : ($this->fine ? 'fino alle '.$this->fine : 'orario delle lezioni');
    }

    public function getElencoAccompagnatoriAttribute(): string
    {
        return $this->accompagnatori->pluck('nominativo')->push($this->altri_accompagnatori)->filter()->join(', ') ?: 'da definire';
    }

    /** Testo con i dati dell'iniziativa e, se indicato, dello studente. */
    public function testoPer(?Alunno $a = null, ?Classe $classe = null): string
    {
        return Segnaposto::applica($this->testo, [
            'alunno' => $a?->nominativo ?? '(nome dello studente)', 'classe' => $a ? $classe?->nome_completo : '(classe)', 'tipo' => self::TIPI[$this->tipo], 'titolo' => $this->titolo, 'data' => $this->periodo, 'orario' => $this->orario,
            'luogo' => $this->luogo ?? 'a scuola', 'accompagnatori' => $this->elenco_accompagnatori, 'costo' => $this->costo > 0 ? number_format((float) $this->costo, 2, ',', '.').' euro' : 'nessuno', 'scadenza' => $this->scadenza->format('d/m/Y'),
        ]);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'created_at', 'updated_at']));
    }
}
