<?php

namespace App\Models;

use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Services\LibriDiTesto;
use App\Support\TipoScuola;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Libri di testo di una classe in un anno scolastico, dalla proposta alla delibera. */
class ElencoLibri extends Model
{
    use Tracciabile;

    public const STATI = ['proposta' => 'Proposta', 'parere' => 'Parere espresso', 'deliberata' => 'Deliberata'];

    protected $table = 'libri_elenchi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['anno_inizio' => 'integer', 'anno' => 'integer', 'gruppi' => 'array', 'tetto' => 'float', 'deliberato_il' => Giorno::class, 'approvato_il' => Giorno::class];
    }

    public function adozioni(): HasMany
    {
        return $this->hasMany(Adozione::class, 'elenco_id')->orderBy('disciplina')->orderBy('consigliato')->orderBy('id');
    }

    public function indirizzoStudio(): BelongsTo
    {
        return $this->belongsTo(Indirizzo::class, 'indirizzo_id');
    }

    public function consiglio(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'consiglio_id');
    }

    public function riunione(): BelongsTo
    {
        return $this->belongsTo(Riunione::class);
    }

    public function scopeOrdinati(Builder $q): void
    {
        $q->orderBy('ordine')->orderBy('anno')->orderBy('sezione');
    }

    /** Elenco della classe nell'anno indicato. */
    public function scopeDi(Builder $q, Classe $c, int $annoInizio): void
    {
        $q->where(['anno_inizio' => $annoInizio, 'ordine' => $c->ordine, 'anno' => $c->anno, 'sezione' => $c->sezione, 'sede' => $c->sede]);
    }

    public function getNomeAttribute(): string
    {
        $ordine = in_array(TipoScuola::attuale(), ['comprensivo', 'omnicomprensivo'], true) ? ' '.['primaria' => 'primaria', 'primo_grado' => 'sec. I', 'secondo_grado' => 'sec. II'][$this->ordine] : '';

        return $this->anno.'ª '.$this->sezione.$ordine.($this->sede ? " {$this->sede}" : '');
    }

    public function getNomeCompletoAttribute(): string
    {
        return $this->nome.($this->indirizzo ? ' - '.$this->indirizzo : '');
    }

    public function getAnnoScolasticoAttribute(): string
    {
        return $this->anno_inizio.'/'.($this->anno_inizio + 1);
    }

    /** Un conto per ogni gruppo di una classe articolata, altrimenti uno solo. @return Collection<int, object> */
    public function conti(): Collection
    {
        $gruppi = $this->gruppi ?: [['nome' => null, 'indirizzo_id' => $this->indirizzo_id]];

        return collect($gruppi)->map(fn ($g) => app(LibriDiTesto::class)->conto($this, $g['nome'], $g['indirizzo_id'] ?? null));
    }

    /** Serve l'approvazione del consiglio di istituto. */
    public function sfora(): bool
    {
        return $this->conti()->contains(fn ($c) => in_array($c->esito, ['motivare', 'oltre'], true));
    }

    /** Famiglie e sito vedono solo le scelte definitive. Gli elenchi del Ministero sono già pubblici. */
    public function pubblico(): bool
    {
        return $this->stato === 'deliberata' && ($this->origine === 'ministero' || $this->approvato_il || ! $this->sfora());
    }

    /** Cura tutto l'elenco: coordinatore, segreteria e dirigenza. */
    public function curatoDa(User $u): bool
    {
        return $u->gestione() || ($this->consiglio && $u->coordina($this->consiglio));
    }

    /** Finché è una proposta ogni docente gestisce i libri delle proprie materie. */
    public function modificabileDa(User $u, ?int $materia): bool
    {
        return $this->stato === 'proposta' && ($this->curatoDa($u) || ($this->consiglio && $u->insegnaMateria($this->consiglio, $materia)));
    }

    /** Materie per cui l'utente può proporre un libro. */
    public function materiePer(User $u): Collection
    {
        if ($this->stato !== 'proposta') {
            return collect();
        }
        $tutte = $this->consiglio?->materie() ?? collect();
        if ($this->curatoDa($u)) {
            return $tutte->isNotEmpty() ? $tutte : Materia::whereNotIn('tipo', ['sostegno', 'studio'])->orderBy('nome')->get();
        }

        return $tutte->filter(fn ($m) => $u->insegnaMateria($this->consiglio, $m->id))->values();
    }
}
