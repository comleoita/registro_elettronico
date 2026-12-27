<?php

namespace App\Models\Sito;

use App\Models\Concerns\Tracciabile;
use App\Models\User;
use App\Services\Minisiti;
use App\Support\Collegamento;
use App\Support\Contrasto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sito tematico curato a parte: Erasmus, eTwinning, biblioteca...
 *
 * Chi ha il permesso Web li gestisce tutti e ne decide dominio e sospensione. Le altre persone
 * valgono solo per il minisito affidato: il redattore scrive, l'amministratore cura anche aspetto,
 * menu, persone e pubblicazione. Gli studenti redattori propongono e un amministratore pubblica,
 * salvo che chi ha il permesso Web consenta la pubblicazione diretta in quel minisito.
 */
class Minisito extends Model
{
    use SoftDeletes, Tracciabile;

    public const COLORI = ['principale' => '#0066cc', 'testata' => '#17324d', 'piede' => '#2f475e'];

    protected $table = 'minisiti';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'bozza'];

    protected function casts(): array
    {
        return ['colori' => 'array', 'testata' => 'array', 'menu' => 'array', 'piede' => 'array', 'sospeso' => 'boolean', 'studenti_pubblicano' => 'boolean', 'dominio_principale' => 'boolean', 'dominio_verificato_il' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $m) => $m->slug ??= self::slugLibero($m->nome));
        static::created(fn (self $m) => $m->contenuti()->create(['tipo' => 'home', 'titolo' => 'Pagina iniziale', 'slug' => 'home', 'stato' => 'pubblicato', 'autore_id' => auth()->id()]));
        foreach (['saved', 'deleted', 'restored'] as $evento) {
            static::$evento(fn () => Minisiti::dimentica());
        }
    }

    public static function slugLibero(string $nome): string
    {
        $base = Str::limit(Str::slug($nome) ?: 'minisito', 70, '');
        for ($n = 1; ; $n++) {
            $slug = $n === 1 ? $base : "$base-$n";
            if (! self::withTrashed()->where('slug', $slug)->exists()) {
                return $slug;
            }
        }
    }

    public function contenuti(): HasMany
    {
        return $this->hasMany(MinisitoContenuto::class);
    }

    public function persone(): HasMany
    {
        return $this->hasMany(MinisitoPersona::class);
    }

    public function file(): HasMany
    {
        return $this->hasMany(File::class);
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function copertina(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    // --- Permessi

    /** "web" per chi gestisce il sito della scuola, altrimenti il ruolo in questo minisito. */
    public function ruoloDi(?User $u): ?string
    {
        return ! $u ? null : ($u->gestisceSito() ? 'web' : $u->minisitiAffidati()->get($this->id));
    }

    public function redige(?User $u): bool
    {
        return $this->ruoloDi($u) !== null;
    }

    public function amministra(?User $u): bool
    {
        return in_array($this->ruoloDi($u), ['web', 'amministratore'], true);
    }

    /** Mette in linea i contenuti senza che altri li approvino. */
    public function pubblica(?User $u): bool
    {
        return $this->amministra($u) || ($this->redige($u) && ($u->personale() || $this->studenti_pubblicano));
    }

    // --- Che cosa vedono i visitatori

    public function visibile(): bool
    {
        return modulo('sito') && $this->stato === 'pubblicato' && ! $this->sospeso && ! $this->trashed();
    }

    public function scopeVisibili(Builder $q): void
    {
        $q->where('stato', 'pubblicato')->where('sospeso', false);
    }

    /** Un file è pubblico solo se compare in qualcosa che è in linea: le immagini delle bozze restano riservate. */
    public function mostraFile(File $f): bool
    {
        if (! $this->visibile() || $f->minisito_id !== $this->id || $f->trashed()) {
            return false;
        }
        if (in_array($f->id, [$this->logo_id, $this->copertina_id], true)) {
            return true;
        }
        $segno = "/file/{$f->id}/";

        return str_contains(json_encode([$this->testata, $this->menu, $this->piede], JSON_UNESCAPED_SLASHES), $segno)
            || $this->contenuti()->inLinea()->where(fn ($q) => $q->where('copertina_id', $f->id)->orWhere('testo', 'like', "%$segno%"))->exists();
    }

    /** Dove è usato un file, comprese bozze e proposte. @return list<string> */
    public function usi(File $f): array
    {
        $segno = "/file/{$f->id}/";
        $dove = $this->contenuti()->get()->filter(fn ($c) => $c->copertina_id === $f->id || ($c->proposta['copertina_id'] ?? null) === $f->id || str_contains($c->testo.($c->proposta['testo'] ?? ''), $segno))->pluck('titolo')->all();
        if (in_array($f->id, [$this->logo_id, $this->copertina_id], true) || str_contains(json_encode([$this->testata, $this->menu, $this->piede], JSON_UNESCAPED_SLASHES), $segno)) {
            $dove[] = 'aspetto del minisito';
        }

        return $dove;
    }

    // --- Indirizzi

    /** Pagina del minisito, sul dominio da cui la si sta guardando. */
    public function url(string $percorso = ''): string
    {
        return rtrim(url(($this->sulDominio() ? '' : 'minisiti/'.$this->slug).'/'.$percorso), '/');
    }

    /** La richiesta in corso arriva dal dominio di questo minisito. */
    public function sulDominio(): bool
    {
        return request()->attributes->get('minisito') === $this->id;
    }

    /** L'unico indirizzo ufficiale della pagina, uguale da qualunque dominio la si apra. */
    public function canonico(string $percorso = ''): string
    {
        return $this->dominio && $this->dominio_principale ? rtrim($this->urlDominio().'/'.$percorso, '/')
            : rtrim(Collegamento::assoluto('/minisiti/'.$this->slug.'/'.$percorso), '/');
    }

    /** Stesso protocollo e stessa porta dell'indirizzo principale del registro. */
    public function urlDominio(): ?string
    {
        $u = parse_url((string) config('app.url'));

        return $this->dominio ? ($u['scheme'] ?? 'https').'://'.$this->dominio.(isset($u['port']) ? ':'.$u['port'] : '') : null;
    }

    // --- Aspetto

    public function colore(string $quale): string
    {
        $c = $this->colori[$quale] ?? null;

        return Contrasto::valido($c) ? strtolower($c) : self::COLORI[$quale];
    }

    /** Variabili CSS: i testi su fondo colorato sono bianchi o neri, secondo quale si legge meglio. */
    public function stile(): string
    {
        $c = array_map($this->colore(...), array_combine(array_keys(self::COLORI), array_keys(self::COLORI)));
        $principale = Contrasto::suBianco($c['principale']);

        return "--sezione:$principale;--mini:$principale;--mini-testata:{$c['testata']};--mini-testata-testo:".Contrasto::testoSu($c['testata']).";--mini-piede:{$c['piede']};--mini-piede-testo:".Contrasto::testoSu($c['piede']);
    }

    /**
     * Voci da mostrare. Senza un menu scelto a mano: inizio, pagine in linea e notizie.
     *
     * @return Collection<int, array{nome: string, url: string, voci: list<array{nome: string, url: string}>}>
     */
    public function voci(bool $anteprima = false): Collection
    {
        $contenuti = $this->contenuti()->when(! $anteprima, fn ($q) => $q->inLinea())->orderBy('ordine')->orderBy('titolo')->get()->each->setRelation('minisito', $this)->keyBy('id');
        $righe = $this->menu ?: [
            ['nome' => 'Inizio', 'apre' => 'home'],
            ...$contenuti->where('tipo', 'pagina')->filter->inLinea()->map(fn ($c) => ['nome' => Str::limit($c->titolo, 40), 'apre' => 'c:'.$c->id])->values(),
            ...($contenuti->where('tipo', 'notizia')->filter->inLinea()->isNotEmpty() ? [['nome' => 'Notizie', 'apre' => 'notizie']] : []),
        ];
        $voci = [];
        foreach ($righe as $r) {
            $url = self::destinazione($this, $r, $contenuti);
            if (! $url) {
                continue;
            }
            $v = ['nome' => $r['nome'], 'url' => $url];
            if (! empty($r['sotto']) && $voci) {
                $voci[array_key_last($voci)]['voci'][] = $v;
            } else {
                $voci[] = $v + ['voci' => []];
            }
        }

        return collect($voci);
    }

    /** Collegamenti di testata e piè di pagina. @return list<array{nome: string, url: string}> */
    public function collegamenti(array $righe, bool $anteprima = false): array
    {
        $contenuti = $this->contenuti()->when(! $anteprima, fn ($q) => $q->inLinea())->get()->each->setRelation('minisito', $this)->keyBy('id');

        return array_values(array_filter(array_map(fn ($r) => ($u = self::destinazione($this, $r, $contenuti)) ? ['nome' => $r['nome'], 'url' => $u] : null, $righe)));
    }

    private static function destinazione(self $m, array $r, Collection $contenuti): ?string
    {
        return match (true) {
            $r['apre'] === 'home' => $m->url(),
            $r['apre'] === 'notizie' => $m->url('notizie'),
            str_starts_with($r['apre'], 'c:') => $contenuti->get((int) substr($r['apre'], 2))?->url,
            // Un percorso senza dominio è una pagina del sito della scuola, tranne i file del minisito.
            default => match (true) {
                ! str_starts_with((string) ($r['url'] ?? ''), '/') => $r['url'] ?? null,
                str_starts_with($r['url'], '/file/') => url($r['url']),
                default => app(Minisiti::class)->scuola($r['url']),
            },
        };
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['created_at', 'updated_at']));
    }
}
