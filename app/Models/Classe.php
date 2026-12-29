<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use App\Support\TipoScuola;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Classe extends Model
{
    use Tracciabile;

    protected $table = 'classi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['anno' => 'integer', 'ore_settimanali' => 'integer', 'ore_giorni' => 'array'];
    }

    public function annoScolastico(): BelongsTo
    {
        return $this->belongsTo(AnnoScolastico::class);
    }

    protected static function booted(): void
    {
        static::saved(function (self $c) {
            TipoScuola::dimentica();
            Plesso::conosci($c->sede);
        });
        static::deleted(fn () => TipoScuola::dimentica());
        // Le materie del quadro orario entrano in elenco quando una classe adotta l'indirizzo.
        static::saved(function (self $c) {
            if ($c->indirizzo_id && ($c->wasRecentlyCreated || $c->wasChanged(['indirizzo_id', 'anno']))) {
                $c->load('indirizzoStudio')->indirizzoStudio?->preparaMaterie($c->anno);
            }
        });
    }

    /** Aula in cui la classe fa lezione di solito. */
    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    public function indirizzoStudio(): BelongsTo
    {
        return $this->belongsTo(Indirizzo::class, 'indirizzo_id');
    }

    /** Gruppi di una classe articolata, ciascuno con il proprio indirizzo; le altre classi non ne hanno. */
    public function gruppi(): HasMany
    {
        return $this->hasMany(GruppoClasse::class)->orderBy('nome');
    }

    public function articolata(): bool
    {
        return $this->gruppi->isNotEmpty();
    }

    /** L'indirizzo mostrato di una classe articolata riunisce quelli dei gruppi. */
    public function aggiornaDenominazione(): void
    {
        $nome = $this->articolata()
            ? mb_strimwidth($this->gruppi->map->denominazione->unique()->join(' / '), 0, 120, '…')
            : preg_replace('/ \(nuovo ordinamento\)$/', '', (string) $this->indirizzoStudio?->nome);
        if ($nome !== '' && $nome !== $this->indirizzo) {
            $this->update(['indirizzo' => $nome]);
        }
    }

    /** @var array<int, int|null>|null gruppo per alunno */
    private ?array $gruppoPerAlunno = null;

    public function gruppoDi(Alunno $a): ?GruppoClasse
    {
        if (! $this->articolata()) {
            return null;
        }
        $this->gruppoPerAlunno ??= $this->iscrizioni()->pluck('gruppo_id', 'alunno_id')->all();

        return $this->gruppi->firstWhere('id', $this->gruppoPerAlunno[$a->id] ?? null);
    }

    /** @var Collection<int, Cattedra>|null cattedre con voto */
    private ?Collection $conVoto = null;

    /** Vero se l'alunno frequenta la materia: conta il suo gruppo e la scelta sull'ora di religione. */
    public function segue(Alunno $a, Materia $m): bool
    {
        if ($m->oraDiReligione()) {
            return $a->segue($m->tipo);
        }
        if (! $this->articolata()) {
            return true;
        }
        $this->conVoto ??= $this->cattedre()->with('materia')->get()->reject->sostegno();

        return $this->conVoto->contains(fn ($c) => $c->materia_id === $m->id && $c->riguarda($a, $this));
    }

    /** Materie con voto che riguardano l'alunno. */
    public function materiePer(Alunno $a, ?Collection $materie = null): Collection
    {
        return ($materie ?? $this->materie())->filter(fn ($m) => $this->segue($a, $m))->values();
    }

    /** Scelte della scuola sulle materie da svolgere insieme o separate. */
    public function materieArticolate(): HasMany
    {
        return $this->hasMany(MateriaArticolata::class);
    }

    /**
     * Confronto dei quadri orari dei gruppi, una riga per materia. Si propone di svolgere insieme le materie presenti
     * in tutti i gruppi con le stesse ore; la scuola può decidere diversamente per quelle presenti in tutti.
     * Una materia comune con ore diverse si svolge insieme per le ore del gruppo che ne ha meno.
     *
     * @return Collection<string, object{materia: string, righe: Collection, inTutti: bool, proposta: bool, insieme: bool, comune: ?QuadroOrario}>
     */
    public function quadroArticolato(): Collection
    {
        $quadri = $this->gruppi->mapWithKeys(fn ($g) => [$g->id => $g->setRelation('classe', $this)->quadroOrario()->keyBy('materia')]);
        $scelte = $this->materieArticolate->pluck('insieme', 'materia');

        return $quadri->flatMap(fn ($q) => $q->keys())->unique()->values()->mapWithKeys(function ($materia) use ($quadri, $scelte) {
            $righe = $quadri->map(fn ($q) => $q->get($materia))->filter();
            $inTutti = $righe->count() === $quadri->count();
            $proposta = $inTutti && $righe->map(fn ($r) => $r->ore($this->anno))->unique()->count() === 1;
            $insieme = $inTutti && ($scelte[$materia] ?? $proposta);

            return [$materia => (object) ['materia' => $materia, 'righe' => $righe, 'inTutti' => $inTutti, 'proposta' => $proposta, 'insieme' => $insieme,
                'comune' => $insieme ? $righe->sortBy(fn ($r) => $r->oreProposte($this->anno))->first() : null]];
        });
    }

    /** Quadro delle materie che si insegnano a tutta la classe: in una classe articolata, quelle da svolgere insieme. */
    public function quadroComune(): Collection
    {
        return $this->articolata() ? $this->quadroArticolato()->pluck('comune')->filter()->values() : $this->quadroOrario();
    }

    /** Ore settimanali dell'alunno: quelle del suo gruppo, se indicate. */
    public function orePer(?Alunno $a): int
    {
        return ($a ? $this->gruppoDi($a)?->ore_settimanali : null) ?? $this->ore_settimanali;
    }

    /** Materie previste dal quadro orario ministeriale per l'anno della classe; in una classe articolata, quelle di tutti i gruppi. */
    public function quadroOrario(): Collection
    {
        if ($this->articolata()) {
            return $this->gruppi->flatMap(fn ($g) => $g->setRelation('classe', $this)->quadroOrario())->unique('materia')->values();
        }

        return $this->indirizzoStudio?->quadro($this->anno) ?? collect();
    }

    public function coordinatore(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function segretario(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function cattedre(): HasMany
    {
        return $this->hasMany(Cattedra::class);
    }

    public function scrutini(): HasMany
    {
        return $this->hasMany(Scrutinio::class);
    }

    /** Classe dell'anno prima da cui arrivano gli studenti promossi. */
    public function precedente(): BelongsTo
    {
        return $this->belongsTo(self::class, 'precedente_id');
    }

    public function iscrizioni(): HasMany
    {
        return $this->hasMany(Iscrizione::class);
    }

    public function alunni(): BelongsToMany
    {
        return $this->belongsToMany(Alunno::class, 'iscrizioni')->withPivot('dal', 'al', 'gruppo_id');
    }

    /** Tutte le classi dello stesso anno scolastico, per seguire chi cambia classe durante l'anno. */
    public function dellAnno(): Builder
    {
        return self::query()->where('anno_scolastico_id', $this->anno_scolastico_id)->select('id');
    }

    /** Alunni frequentanti in una data, in ordine alfabetico. */
    public function alunniIl(mixed $data = null): \Illuminate\Database\Eloquent\Collection
    {
        $g = Carbon::parse($data ?? today())->format('Y-m-d');

        return $this->alunni()->where('iscrizioni.dal', '<=', $g)
            ->where(fn ($q) => $q->whereNull('iscrizioni.al')->orWhere('iscrizioni.al', '>=', $g))
            ->orderBy('cognome')->orderBy('nome')->get();
    }

    public function scopeCorrenti(Builder $q): void
    {
        $q->where('anno_scolastico_id', anno_corrente()?->id)->orderBy('ordine')->orderBy('anno')->orderBy('sezione');
    }

    public function getNomeAttribute(): string
    {
        return rtrim($this->anno.'ª '.$this->sezione.' '.TipoScuola::distintivo($this));
    }

    /** Plesso in cui la classe fa lezione. */
    public function plesso(): BelongsTo
    {
        return $this->belongsTo(Plesso::class, 'sede', 'nome');
    }

    /** Inizio e fine delle ore: quelle del plesso, se ha un orario suo. @return Collection<int, OraLezione> */
    public function ore(): Collection
    {
        return Plesso::oreDi($this->sede);
    }

    public function getNomeCompletoAttribute(): string
    {
        return $this->nome.($this->indirizzo ? ' - '.$this->indirizzo : '');
    }

    public function terminale(): bool
    {
        return ($this->ordine === 'secondo_grado' && $this->anno === 5) || ($this->ordine === 'primo_grado' && $this->anno === 3);
    }

    /** Quinta della primaria: chi è ammesso passa alla secondaria di I grado. */
    public function finePrimaria(): bool
    {
        return $this->ordine === 'primaria' && $this->anno === 5;
    }

    /** Esiti fra cui scegliere nello scrutinio finale, o nome di uno solo, secondo la classe. */
    public function esiti(): array
    {
        $esiti = config('registro.esiti');
        if ($this->finePrimaria()) {
            $esiti = ['ammesso' => 'Ammesso al successivo grado dell\'istruzione obbligatoria', 'non_ammesso' => 'Non ammesso al successivo grado dell\'istruzione obbligatoria'] + $esiti;
        }

        return $esiti;
    }

    public function nomeEsito(?string $esito): string
    {
        return $esito === null ? '' : ($this->esiti()[$esito] ?? $esito);
    }

    public function haCredito(): bool
    {
        return $this->ordine === 'secondo_grado' && $this->anno >= 3;
    }

    /** Orario annuale: ore settimanali per 33 settimane convenzionali. */
    public function monteOre(): int
    {
        return $this->ore_settimanali * 33;
    }

    /** Materie con voto insegnate nella classe. */
    public function materie(): Collection
    {
        return Materia::whereIn('id', $this->cattedre()->select('materia_id'))->whereNotIn('tipo', Materia::SENZA_VOTO)->orderBy('ordine')->orderBy('nome')->get();
    }
}
