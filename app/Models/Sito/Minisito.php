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
use Illuminate\Support\Arr;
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

    public const TEMI = ['standard' => 'Standard', 'giornalino' => 'Giornalino'];

    public const MASSIMO_RUBRICHE = 15;

    public const NOME_RUBRICA = 40;

    /** Colori di partenza di un giornalino: testata bianca come la carta. */
    public const CARTA = ['principale' => '#a3123a', 'testata' => '#ffffff', 'piede' => '#1f2328'];

    protected $table = 'minisiti';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'bozza', 'tema' => 'standard', 'barra_scuola' => true];

    protected function casts(): array
    {
        return ['colori' => 'array', 'testata' => 'array', 'menu' => 'array', 'piede' => 'array', 'rubriche' => 'array', 'barra_scuola' => 'boolean', 'sospeso' => 'boolean', 'studenti_pubblicano' => 'boolean', 'dominio_principale' => 'boolean', 'dominio_verificato_il' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $m) => $m->slug ??= self::slugLibero($m->nome));
        // Un giornalino nasce con qualche rubrica: nel menu compaiono solo quelle che hanno articoli.
        static::saving(function (self $m) {
            if ($m->giornalino()) {
                $m->rubriche ??= array_map(fn ($n, $nome) => ['id' => $n + 1, 'nome' => $nome], range(0, 3), ['Scuola', 'Attualità', 'Cultura', 'Sport']);
                $m->colori ??= self::CARTA;
            }
        });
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

    /** Numeri del giornalino in lavorazione nell'impaginatore. */
    public function impaginati(): HasMany
    {
        return $this->hasMany(Impaginato::class);
    }

    public function giochi(): HasMany
    {
        return $this->hasMany(MinisitoGioco::class);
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

    // --- Giornalino

    public function giornalino(): bool
    {
        return $this->tema === 'giornalino';
    }

    /** Tipi di contenuto che il tema mostra: i numeri in PDF esistono solo nel giornalino. @return list<string> */
    public function tipi(): array
    {
        return $this->giornalino() ? ['pagina', 'notizia', 'numero', 'home'] : ['pagina', 'notizia', 'home'];
    }

    /** @return array{id: int, nome: string}|null */
    public function rubrica(int|string|null $quale): ?array
    {
        return ! $this->giornalino() || $quale === null ? null
            : Arr::first($this->rubriche ?? [], fn ($r) => is_int($quale) ? $r['id'] === $quale : Str::slug($r['nome']) === $quale);
    }

    /** Il numero della rubrica con questo nome; se manca si crea, finché c'è posto. */
    public function rubricaPer(string $nome, bool $crea): ?int
    {
        $nome = Str::limit(trim($nome), self::NOME_RUBRICA, '');
        $slug = Str::slug($nome);
        if ($slug === '' || ($r = $this->rubrica($slug))) {
            return $r['id'] ?? null;
        }
        $tutte = $this->rubriche ?? [];
        if (! $crea || ! $this->giornalino() || count($tutte) >= self::MASSIMO_RUBRICHE) {
            return null;
        }
        $id = max([0, ...array_column($tutte, 'id'), (int) $this->contenuti()->withTrashed()->max('rubrica_id')]) + 1;
        $this->update(['rubriche' => [...$tutte, ['id' => $id, 'nome' => $nome]]]);

        return $id;
    }

    public function urlRubrica(array $rubrica): string
    {
        return $this->url('rubriche/'.Str::slug($rubrica['nome']));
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

    /** Copia qui i contenuti di un altro sito. Gli studenti no: serve chi risponda dei diritti sui contenuti. */
    public function importa(?User $u): bool
    {
        return $this->amministra($u) && $u->personale();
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
            || $this->contenuti()->inLinea()->whereIn('tipo', $this->tipi())->where(fn ($q) => $q->where('copertina_id', $f->id)->orWhere('allegato_id', $f->id)->orWhere('testo', 'like', "%$segno%"))->exists()
            || ($f->immagine() && $this->giochi()->inLinea()->get()->contains(fn ($g) => in_array($f->id, $g->immagini(), true)));
    }

    /** Dove è usato un file, comprese bozze e proposte. @return list<string> */
    public function usi(File $f): array
    {
        $segno = "/file/{$f->id}/";
        $dove = $this->contenuti()->get()->filter(fn ($c) => $c->copertina_id === $f->id || ($c->proposta['copertina_id'] ?? null) === $f->id || $c->allegato_id === $f->id || ($c->proposta['allegato_id'] ?? null) === $f->id || str_contains($c->testo.($c->proposta['testo'] ?? ''), $segno))->pluck('titolo')->all();
        if (in_array($f->id, [$this->logo_id, $this->copertina_id], true) || str_contains(json_encode([$this->testata, $this->menu, $this->piede], JSON_UNESCAPED_SLASHES), $segno)) {
            $dove[] = 'aspetto del minisito';
        }
        if ($f->immagine()) {
            array_push($dove, ...$this->impaginati()->get()->filter(fn ($i) => in_array($f->id, $i->immagini(), true))->pluck('titolo')->all(), ...$this->giochi()->get()->filter(fn ($g) => in_array($f->id, $g->immagini(), true))->map(fn ($g) => 'gioco: '.$g->titolo)->all());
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
     * Voci da mostrare. Senza un menu scelto a mano: inizio, pagine in linea e notizie;
     * in un giornalino le rubriche che hanno articoli, le pagine e i numeri.
     *
     * @return Collection<int, array{nome: string, url: string, voci: list<array{nome: string, url: string}>}>
     */
    public function voci(bool $anteprima = false): Collection
    {
        $contenuti = $this->contenuti()->whereIn('tipo', $this->tipi())->when(! $anteprima, fn ($q) => $q->inLinea())->orderBy('ordine')->orderBy('titolo')->get()->each->setRelation('minisito', $this)->keyBy('id');
        $pagine = $contenuti->where('tipo', 'pagina')->filter->inLinea()->map(fn ($c) => ['nome' => Str::limit($c->titolo, 40), 'apre' => 'c:'.$c->id])->values();
        $articoli = $contenuti->where('tipo', 'notizia')->filter->inLinea();
        $rubriche = array_filter($this->giornalino() ? $this->rubriche ?? [] : [], fn ($r) => $articoli->contains('rubrica_id', $r['id']));
        $righe = $this->menu ?: [
            ['nome' => $this->giornalino() ? 'Prima pagina' : 'Inizio', 'apre' => 'home'],
            ...array_map(fn ($r) => ['nome' => $r['nome'], 'apre' => 'r:'.$r['id']], array_values($rubriche)),
            ...($this->giornalino() ? [] : $pagine),
            ...($articoli->isNotEmpty() && ! $rubriche ? [['nome' => $this->giornalino() ? 'Articoli' : 'Notizie', 'apre' => 'notizie']] : []),
            ...($contenuti->where('tipo', 'numero')->filter->inLinea()->isNotEmpty() ? [['nome' => 'Numeri', 'apre' => 'numeri']] : []),
            ...($this->giochi()->inLinea()->exists() ? [['nome' => 'Giochi', 'apre' => 'giochi']] : []),
            ...($this->giornalino() ? $pagine : []),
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
        $contenuti = $this->contenuti()->whereIn('tipo', $this->tipi())->when(! $anteprima, fn ($q) => $q->inLinea())->get()->each->setRelation('minisito', $this)->keyBy('id');

        return array_values(array_filter(array_map(fn ($r) => ($u = self::destinazione($this, $r, $contenuti)) ? ['nome' => $r['nome'], 'url' => $u] : null, $righe)));
    }

    private static function destinazione(self $m, array $r, Collection $contenuti): ?string
    {
        return match (true) {
            $r['apre'] === 'home' => $m->url(),
            $r['apre'] === 'notizie' => $m->url('notizie'),
            $r['apre'] === 'giochi' => $m->url('giochi'),
            $r['apre'] === 'numeri' => $m->giornalino() ? $m->url('numeri') : null,
            str_starts_with($r['apre'], 'r:') => ($x = $m->rubrica((int) substr($r['apre'], 2))) ? $m->urlRubrica($x) : null,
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
