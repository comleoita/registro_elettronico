<?php

namespace App\Models\Sito;

use App\Casts\FormattatoSito;
use App\Enums\Ruolo;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use App\Models\Indirizzo;
use App\Models\User;
use App\Models\VersioneTesto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Contenuto del sito della scuola: i tipi e i loro campi stanno in config/sito.php. */
class Contenuto extends Model
{
    use Protocollabile, SoftDeletes, Tracciabile;

    protected $table = 'sito_contenuti';

    protected $guarded = ['id'];

    protected $attributes = ['stato' => 'bozza', 'visibilita' => 'tutti'];

    protected function casts(): array
    {
        return ['testo' => FormattatoSito::class, 'dati' => 'array', 'dal' => 'datetime', 'al' => 'datetime', 'inizio' => 'datetime', 'fine' => 'datetime', 'in_evidenza' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $c) => $c->slug ??= self::slugLibero($c->tipo, $c->titolo));
        // Prima di ogni modifica si conserva il testo precedente.
        static::updating(function (self $c) {
            if ($c->isDirty('testo') && $c->getOriginal('testo')) {
                $c->versioni()->create(['testo' => $c->getOriginal('testo'), 'autore_id' => auth()->id()]);
            }
        });
    }

    public static function slugLibero(string $tipo, string $titolo, ?int $tranne = null): string
    {
        $base = Str::limit(Str::slug($titolo) ?: 'contenuto', 100, '');
        for ($n = 1; ; $n++) {
            $slug = $n === 1 ? $base : "$base-$n";
            if (! self::withTrashed()->where('tipo', $tipo)->where('slug', $slug)->when($tranne, fn ($q) => $q->whereKeyNot($tranne))->exists()) {
                return $slug;
            }
        }
    }

    public function versioni(): MorphMany
    {
        return $this->morphMany(VersioneTesto::class, 'documento')->latest('id');
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function genitore(): BelongsTo
    {
        return $this->belongsTo(self::class, 'genitore_id');
    }

    public function figli(): HasMany
    {
        return $this->hasMany(self::class, 'genitore_id')->orderBy('ordine')->orderBy('titolo');
    }

    public function copertina(): BelongsTo
    {
        return $this->belongsTo(File::class, 'copertina_id');
    }

    public function file(): HasMany
    {
        return $this->hasMany(File::class)->orderBy('ordine')->orderBy('id');
    }

    public function allegati(): HasMany
    {
        return $this->file()->where('uso', 'allegato');
    }

    public function galleria(): HasMany
    {
        return $this->file()->where('uso', 'galleria');
    }

    public function argomenti(): BelongsToMany
    {
        return $this->belongsToMany(Argomento::class, 'sito_argomento_contenuto')->orderBy('nome');
    }

    public function aree(): HasMany
    {
        return $this->hasMany(Area::class)->orderBy('ordine')->orderBy('id');
    }

    /** Chi può curare questa pagina senza avere il permesso Web. */
    public function curatori(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'sito_assegnazioni');
    }

    public function tipo(?string $voce = null): mixed
    {
        $t = config('sito.tipi')[$this->tipo];

        return $voce ? ($t[$voce] ?? null) : $t;
    }

    public function getUrlAttribute(): string
    {
        return url($this->tipo('percorso').'/'.$this->slug);
    }

    public function getSezioneAttribute(): ?string
    {
        if ($this->tipo !== 'pagina') {
            return $this->tipo('sezione');
        }
        // Una pagina prende la sezione della voce di menu che la apre, sua o della pagina che la contiene.
        $voci = Voce::whereNotNull('contenuto_id')->with('genitore')->get()->keyBy('contenuto_id');
        for ($p = $this, $n = 0; $p && $n < 5; $p = $p->genitore, $n++) {
            if ($v = $voci->get($p->id)) {
                return $v->genitore?->chiave ?? $v->chiave;
            }
        }

        return null;
    }

    /** Campo proprio del tipo. */
    public function dato(string $campo): mixed
    {
        return $this->dati[$campo] ?? null;
    }

    /** Contenuto collegato in un campo, se il visitatore può vederlo. */
    public function collegato(string $campo): ?self
    {
        return $this->dato($campo) ? self::visibili(auth()->user())->find($this->dato($campo)) : null;
    }

    /** @return Collection<int, self> */
    public function collegati(string $campo): Collection
    {
        return $this->dato($campo) ? self::visibili(auth()->user())->whereIn('id', (array) $this->dato($campo))->orderBy('titolo')->get() : collect();
    }

    /** Contenuti che citano questo in uno dei campi indicati. */
    public function citatoDa(string $tipo, string $campo): Collection
    {
        return self::visibili(auth()->user())->where('tipo', $tipo)->orderBy('titolo')->get()->filter(fn ($c) => in_array($this->id, array_map('intval', (array) $c->dato($campo)), true))->values();
    }

    public function indirizzoStudi(): ?Indirizzo
    {
        return $this->dato('indirizzo_id') ? Indirizzo::with('materie')->find($this->dato('indirizzo_id')) : null;
    }

    /** Riassunto per gli elenchi: se manca si usa l'inizio del testo. */
    public function getAbstractAttribute(): string
    {
        return $this->sommario ?: Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $this->testo)), ENT_QUOTES | ENT_HTML5))), 160);
    }

    /** Livelli di visibilità aperti all'utente (null: visitatore). */
    public static function livelli(?User $u): array
    {
        return array_keys(array_filter([
            'tutti' => true,
            'accesso' => (bool) $u,
            'personale' => $u && ($u->personale() || $u->ata()),
            'docenti' => (bool) ($u?->dirigenza() || $u?->insegnante()),
            'segreteria' => (bool) $u?->gestione(),
            'studenti' => $u && ($u->dirigenza() || $u->ruolo === Ruolo::Studente),
            'famiglie' => $u && ($u->dirigenza() || $u->ruolo === Ruolo::Genitore),
        ]));
    }

    /** In linea adesso: pubblicato e nel suo periodo. */
    public function scopeInLinea(Builder $q): void
    {
        $q->where('stato', 'pubblicato')->where(fn ($w) => $w->whereNull('dal')->orWhere('dal', '<=', now()))->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', now()));
    }

    public function scopeVisibili(Builder $q, ?User $u): void
    {
        $q->inLinea()->when(! $u?->gestisceSito(), fn ($w) => $w->whereIn('visibilita', self::livelli($u)));
    }

    public function scopeRecenti(Builder $q): void
    {
        $q->orderByRaw('coalesce(dal, created_at) desc')->orderByDesc('id');
    }

    public function scopeCerca(Builder $q, string $testo): void
    {
        foreach (array_filter(preg_split('/\s+/u', $testo)) as $p) {
            $p = str_replace(['%', '_'], '', $p);
            $q->where(fn ($w) => $w->where('titolo', 'like', "%$p%")->orWhere('sommario', 'like', "%$p%")->orWhere('testo', 'like', "%$p%")->orWhereHas('argomenti', fn ($a) => $a->where('nome', 'like', "%$p%")));
        }
    }

    public function inLinea(): bool
    {
        return $this->stato === 'pubblicato' && (! $this->dal || $this->dal <= now()) && (! $this->al || $this->al >= now());
    }

    /** Il periodo di pubblicazione è finito. */
    public function scaduto(): bool
    {
        return $this->stato === 'pubblicato' && $this->al !== null && $this->al < now();
    }

    public function vede(?User $u): bool
    {
        if ($u?->gestisceSito() || ($u && $this->cura($u))) {
            return true;
        }

        return $this->inLinea() && in_array($this->visibilita, self::livelli($u), true);
    }

    /** Chi cura una pagina cura anche quelle che contiene. */
    public function cura(User $u): bool
    {
        if ($u->gestisceSito()) {
            return true;
        }
        $sue = $u->pagineAssegnate();
        for ($p = $this, $n = 0; $p && $n < 6 && $sue->isNotEmpty(); $p = $p->genitore, $n++) {
            if ($sue->contains($p->id)) {
                return true;
            }
        }

        return false;
    }

    public function getDataAttribute(): ?Carbon
    {
        return $this->dal ?? $this->created_at;
    }

    /** Date di un evento tra due giorni; quelli che si ripetono compaiono in ogni giorno della settimana scelto. @return list<Carbon> */
    public function giorni(Carbon $da, Carbon $a): array
    {
        if (! $this->inizio) {
            return [];
        }
        $fine = ($this->fine ?? $this->inizio)->copy()->startOfDay();
        $ripete = array_map('intval', (array) $this->dato('giorni'));
        $date = [];
        for ($g = $this->inizio->copy()->startOfDay()->max($da->copy()->startOfDay()); $g <= $fine && $g <= $a; $g->addDay()) {
            if (! $ripete || in_array($g->dayOfWeekIso, $ripete, true)) {
                $date[] = $g->copy();
            }
        }

        return $date;
    }

    public function getPeriodoAttribute(): string
    {
        if (! $this->inizio) {
            return '';
        }
        $ora = fn (Carbon $d) => $d->format('H:i') === '00:00' ? '' : ' alle '.$d->format('H:i');
        $giorno = fn (Carbon $d) => $d->locale('it')->translatedFormat('j F Y');
        if (! $this->fine || $this->fine->isSameDay($this->inizio)) {
            return $giorno($this->inizio).($ora($this->inizio) ? ($this->fine && $ora($this->fine) ? ' dalle '.$this->inizio->format('H:i').$ora($this->fine) : $ora($this->inizio)) : '');
        }
        $nomi = array_intersect_key(config('registro.giorni') + [7 => 'Domenica'], array_flip(array_map('intval', (array) $this->dato('giorni'))));

        return 'Dal '.$giorno($this->inizio).' al '.$giorno($this->fine).($nomi ? ', ogni '.mb_strtolower(implode(', ', $nomi)) : '').($ora($this->inizio) ? ', ore '.$this->inizio->format('H:i').($ora($this->fine) ? '-'.$this->fine->format('H:i') : '') : '');
    }

    /** Campi richiesti dal modello ministeriale ancora vuoti. @return list<string> */
    public function mancanti(): array
    {
        $m = $this->sommario ? [] : ['Descrizione breve'];
        if (! $this->testo && ! in_array($this->tipo, ['persona'], true)) {
            $m[] = $this->tipo('testo');
        }
        foreach ($this->tipo('campi') as $k => $c) {
            if ($c['serve'] && ! $this->dato($k)) {
                $m[] = $c['nome'];
            }
        }

        return $m;
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['testo', 'dati', 'visite', 'created_at', 'updated_at']));
    }
}
