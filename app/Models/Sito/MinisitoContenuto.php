<?php

namespace App\Models\Sito;

use App\Casts\FormattatoSito;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use App\Models\VersioneTesto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Pagina, notizia o testo iniziale di un minisito. Sta in una tabella sua: nessuna pagina
 * del sito della scuola può mostrarla o modificarla per sbaglio.
 */
class MinisitoContenuto extends Model
{
    use SoftDeletes, Tracciabile;

    public const TIPI = ['pagina' => ['Pagina', 'pagine'], 'notizia' => ['Notizia', 'notizie'], 'numero' => ['Numero in PDF', 'numeri'], 'home' => ['Pagina iniziale', '']];

    /** Campi che un redattore può proporre su un contenuto già in linea. */
    public const CAMPI = ['titolo', 'sommario', 'testo', 'copertina_id', 'rubrica_id', 'firma', 'allegato_id'];

    protected $table = 'minisito_contenuti';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'bozza'];

    protected function casts(): array
    {
        return ['testo' => FormattatoSito::class, 'pubblicato_il' => 'datetime', 'proposta' => 'array', 'in_evidenza' => 'boolean', 'rubrica_id' => 'integer', 'allegato_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $c) => $c->slug ??= self::slugLibero($c));
        static::saving(function (self $c) {
            $c->modificato_da = auth()->id() ?? $c->modificato_da;
            if ($c->stato === 'pubblicato') {
                $c->pubblicato_il ??= now();
            }
        });
        // Prima di ogni modifica si conserva il testo precedente.
        static::updating(function (self $c) {
            if ($c->isDirty('testo') && $c->getOriginal('testo')) {
                $c->versioni()->create(['testo' => $c->getOriginal('testo'), 'autore_id' => $c->getOriginal('modificato_da')]);
            }
        });
    }

    public static function slugLibero(self $c): string
    {
        $base = Str::limit(Str::slug($c->titolo) ?: 'pagina', 100, '');
        for ($n = 1; ; $n++) {
            $slug = $n === 1 ? $base : "$base-$n";
            if (! self::withTrashed()->where(['minisito_id' => $c->minisito_id, 'tipo' => $c->tipo, 'slug' => $slug])->when($c->exists, fn ($q) => $q->whereKeyNot($c->id))->exists()) {
                return $slug;
            }
        }
    }

    public function minisito(): BelongsTo
    {
        return $this->belongsTo(Minisito::class);
    }

    public function copertina(): BelongsTo
    {
        return $this->belongsTo(File::class, 'copertina_id');
    }

    /** Il PDF di un numero del giornalino. */
    public function allegato(): BelongsTo
    {
        return $this->belongsTo(File::class, 'allegato_id');
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function redattore(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modificato_da');
    }

    public function proponente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposta_da');
    }

    public function versioni(): MorphMany
    {
        return $this->morphMany(VersioneTesto::class, 'documento')->latest('id');
    }

    public function scopeInLinea(Builder $q): void
    {
        $q->where('stato', 'pubblicato');
    }

    public function inLinea(): bool
    {
        return $this->stato === 'pubblicato' && ! $this->trashed();
    }

    /** Aspetta che qualcuno lo pubblichi. */
    public function scopeInAttesa(Builder $q): void
    {
        $q->where(fn ($w) => $w->where('stato', 'da_approvare')->orWhereNotNull('proposta'));
    }

    /** Copia non salvata con le modifiche proposte, per il modulo e per l'anteprima. */
    public function conProposta(): self
    {
        $c = clone $this;
        if ($this->proposta) {
            $c->fill(array_intersect_key($this->proposta, array_flip(self::CAMPI)))->unsetRelation('copertina')->unsetRelation('allegato');
        }

        return $c;
    }

    public function tipo(string $voce): ?string
    {
        return $voce !== 'nome' ? null : ($this->tipo === 'notizia' && $this->minisito?->giornalino() ? 'Articolo' : self::TIPI[$this->tipo][0]);
    }

    public function getPercorsoAttribute(): string
    {
        return $this->tipo === 'home' ? '' : self::TIPI[$this->tipo][1].'/'.$this->slug;
    }

    /** @return array{id: int, nome: string}|null */
    public function getRubricaAttribute(): ?array
    {
        return $this->minisito->rubrica($this->rubrica_id);
    }

    public function getUrlAttribute(): string
    {
        return $this->minisito->url($this->percorso);
    }

    public function getDataAttribute(): Carbon
    {
        return $this->pubblicato_il ?? $this->created_at;
    }

    /** Riassunto per gli elenchi: se manca si usa l'inizio del testo. */
    public function getAbstractAttribute(): string
    {
        return $this->sommario ?: Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $this->testo)), ENT_QUOTES | ENT_HTML5))), 160);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'proposta', 'created_at', 'updated_at']));
    }
}
