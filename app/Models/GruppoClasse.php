<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Parte di una classe articolata, con il proprio indirizzo di studio. */
class GruppoClasse extends Model
{
    use Tracciabile;

    protected $table = 'gruppi_classe';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ore_settimanali' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(function (self $g) {
            $g->load('indirizzoStudio')->indirizzoStudio?->preparaMaterie($g->classe->anno);
            $g->classe->unsetRelation('gruppi')->aggiornaDenominazione();
        });
        static::deleted(fn (self $g) => $g->classe->unsetRelation('gruppi')->aggiornaDenominazione());
    }

    /** Classi e, sotto quelle articolate, i loro gruppi: ["3" => "3ª C", "g7" => "3ª C Informatica"]. */
    public static function opzioni(Collection $classi, bool $complete = true): Collection
    {
        return $classi->mapWithKeys(fn ($c) => [(string) $c->id => $complete ? $c->nome_completo : $c->nome]
            + $c->gruppi->mapWithKeys(fn ($g) => ["g{$g->id}" => $c->nome.' '.$g->nome.' (gruppo)'])->all());
    }

    /**
     * Legge una scelta di opzioni().
     *
     * @return array{0: Classe, 1: ?self}|null
     */
    public static function daScelta(mixed $v): ?array
    {
        if (preg_match('/^g(\d+)$/', (string) $v, $m)) {
            $g = self::with('classe')->find($m[1]);

            return $g ? [$g->classe, $g] : null;
        }
        $c = ctype_digit((string) $v) ? Classe::find($v) : null;

        return $c ? [$c, null] : null;
    }

    public static function regola(): \Closure
    {
        return fn ($attributo, $v, $errore) => self::daScelta($v) || $errore('La classe scelta non esiste.');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function indirizzoStudio(): BelongsTo
    {
        return $this->belongsTo(Indirizzo::class, 'indirizzo_id');
    }

    /** Aula scelta dalla scuola per quando un'altra parte della classe occupa la sua. */
    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    public function iscrizioni(): HasMany
    {
        return $this->hasMany(Iscrizione::class, 'gruppo_id');
    }

    public function cattedre(): HasMany
    {
        return $this->hasMany(Cattedra::class, 'gruppo_id');
    }

    public function quadroOrario(): Collection
    {
        return $this->indirizzoStudio?->quadro($this->classe->anno) ?? collect();
    }

    /** Materie che il gruppo svolge per conto proprio: quelle separate e le ore in più di una materia comune. */
    public function quadroSeparato(): Collection
    {
        return $this->classe->quadroArticolato()
            ->filter(fn ($m) => $m->righe->has($this->id) && (! $m->insieme || $m->righe[$this->id]->oreProposte($this->classe->anno) > $m->comune->oreProposte($this->classe->anno)))
            ->map(fn ($m) => $m->righe[$this->id])->values();
    }

    public function getDenominazioneAttribute(): string
    {
        return $this->indirizzo ?: preg_replace('/ \(nuovo ordinamento\)$/', '', $this->indirizzoStudio?->nome ?? $this->nome);
    }

    /** Due o tre lettere per i quadri stretti: "Scienze applicate" diventa SA, "Scientifico" SC. */
    public function getSiglaAttribute(): string
    {
        $parole = array_values(array_filter(preg_split('/[^\p{L}\d]+/u', $this->nome), fn ($p) => mb_strlen($p) > 2)) ?: [$this->nome];

        return mb_strtoupper(count($parole) > 1 ? implode('', array_map(fn ($p) => mb_substr($p, 0, 1), array_slice($parole, 0, 3))) : mb_substr($parole[0], 0, 2));
    }

    public function getNomeCompletoAttribute(): string
    {
        return $this->classe->nome.' '.$this->nome;
    }
}
