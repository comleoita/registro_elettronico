<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Models\Concerns\ConVersioni;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Piano di lavoro, programma svolto e relazione di una cattedra, oppure documento del consiglio di classe. */
class DocumentoDidattico extends Model
{
    use ConVersioni, Protocollabile, Tracciabile;

    public const CAMPO_TESTO = 'testo';

    public const TIPI = ['piano_lavoro' => 'Piano di lavoro annuale', 'programma_svolto' => 'Programma svolto', 'relazione_finale' => 'Relazione finale', 'documento_maggio' => 'Documento del 15 maggio'];

    public const STATI = ['bozza' => 'Bozza', 'consegnato' => 'Consegnato', 'restituito' => 'Restituito', 'approvato' => 'Approvato'];

    /** Solo questi si possono pubblicare a famiglie e studenti. */
    public const PUBBLICABILI = ['programma_svolto', 'documento_maggio'];

    protected $table = 'documenti_didattici';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['testo' => Formattato::class, 'consegnato_il' => 'datetime', 'esaminato_il' => 'datetime', 'pubblicato_il' => 'datetime'];
    }

    /** Tipi richiesti a ogni cattedra. */
    public static function perCattedra(): array
    {
        return array_diff_key(self::TIPI, ['documento_maggio' => 1]);
    }

    public static function richiestoAllaClasse(Classe $c): bool
    {
        return $c->ordine === 'secondo_grado' && $c->terminale();
    }

    /** I documenti sono dovuti dai titolari; compresenza, sostegno e potenziamento possono aggiungerli. */
    public static function dovutoDa(Cattedra $c): bool
    {
        return $c->tipo === 'titolare' && $c->materia->conVoto() && ! $c->civica();
    }

    public static function chiave(string $tipo, int $id): string
    {
        return $tipo.':'.$id;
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

    public function cattedra(): BelongsTo
    {
        return $this->belongsTo(Cattedra::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function esaminatore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'esaminato_da');
    }

    public function contributi(): HasMany
    {
        return $this->hasMany(ContributoDocumento::class, 'documento_id');
    }

    public function allegati(): MorphMany
    {
        return $this->morphMany(Allegato::class, 'allegabile');
    }

    public function getTitoloAttribute(): string
    {
        return self::TIPI[$this->tipo].' - '.($this->materia ? ($this->cattedra?->materia_gruppo ?? $this->materia->nome).', ' : '').$this->classe->nome;
    }

    public function diClasse(): bool
    {
        return $this->tipo === 'documento_maggio';
    }

    public function aperto(): bool
    {
        return in_array($this->stato, ['bozza', 'restituito'], true);
    }

    public function pubblicabile(): bool
    {
        return in_array($this->tipo, self::PUBBLICABILI, true);
    }

    /** È compito suo: docente o supplente della cattedra, oppure coordinatore della classe. */
    public function responsabile(User $u): bool
    {
        return $this->diClasse() ? $u->coordina($this->classe) : ($this->cattedra_id && $u->cattedreAttive()->contains('id', $this->cattedra_id));
    }

    public function scrive(User $u): bool
    {
        return $this->aperto() && $this->responsabile($u);
    }

    /** Esamina la dirigenza; un vicedirigente che insegna non approva i propri documenti. */
    public function esamina(User $u): bool
    {
        return $u->dirigente() || ($u->dirigenza() && ! $this->responsabile($u) && $this->autore_id !== $u->id);
    }

    public function vede(User $u): bool
    {
        if ($u->famiglia()) {
            return $this->pubblicato_il && $u->alunniSeguiti()->contains(fn ($a) => $a->classe?->id === $this->classe_id && $this->riguarda($a));
        }

        return match (true) {
            $u->dirigenza(), $this->autore_id === $u->id, $this->responsabile($u) => true,
            // Il documento di classe è un lavoro comune; degli altri i colleghi vedono la versione approvata.
            $u->coordina($this->classe) => $this->stato !== 'bozza',
            $u->insegnaIn($this->classe) => $this->diClasse() || $this->stato === 'approvato',
            $u->segreteria() => $this->pubblicato_il !== null,
            default => false,
        };
    }

    public function riguarda(Alunno $a): bool
    {
        // Un documento di sostegno rivelerebbe alle altre famiglie che nella classe c'è un alunno seguito.
        if ($this->cattedra?->sostegno() || $this->materia?->tipo === 'sostegno') {
            return false;
        }

        return $this->cattedra ? $this->cattedra->riguarda($a) : (! $this->materia?->oraDiReligione() || $a->segue($this->materia->tipo));
    }

    public static function perFamiglia(Alunno $a, Classe $c): Collection
    {
        return self::with(['materia', 'classe', 'allegati'])->where('classe_id', $c->id)->whereNotNull('pubblicato_il')->get()->filter->riguarda($a)->sortBy('titolo')->values();
    }

    public function scopeCorrenti(Builder $q): void
    {
        $q->where('anno_scolastico_id', anno_corrente()?->id);
    }

    /** @return array<string, Carbon> scadenze dell'anno in corso */
    public static function scadenze(): array
    {
        return ScadenzaDocumento::where('anno_scolastico_id', anno_corrente()?->id)->get()->mapWithKeys(fn ($s) => [$s->tipo => $s->data])->all();
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'osservazioni', 'created_at', 'updated_at'])) + (isset($dati['testo']) ? ['testo' => 'aggiornato'] : []);
    }
}
