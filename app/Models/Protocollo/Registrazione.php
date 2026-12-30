<?php

namespace App\Models\Protocollo;

use App\Casts\Giorno;
use App\Models\Alunno;
use App\Models\CertificazioneCompetenze;
use App\Models\DocumentoAlunno;
use App\Models\Richiesta;
use App\Models\Scrutinio;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use LogicException;

/** Registrazione di protocollo. I dati essenziali non cambiano mai: una registrazione sbagliata si annulla. */
class Registrazione extends Model
{
    /** Tutto il resto è fissato dal momento della registrazione (art. 53, D.P.R. 445/2000). */
    private const VARIABILI = ['voce_id', 'conservazione', 'riservata', 'riservata_fino', 'rispondere_entro', 'risposta_il', 'collocazione', 'updated_at'];

    private const ANNULLAMENTO = ['annullata_il', 'annullata_da', 'annullamento_operatore', 'annullamento_motivo', 'annullamento_provvedimento', 'chiave', 'updated_at'];

    protected $table = 'protocollo_registrazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['registrata_il' => 'datetime', 'arrivata_il' => 'datetime', 'scartata_il' => 'datetime', 'mittente_data' => Giorno::class, 'riservata' => 'boolean', 'riservata_fino' => Giorno::class, 'rispondere_entro' => Giorno::class, 'risposta_il' => 'datetime', 'emergenza_il' => 'datetime', 'annullata_il' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $r) {
            if ($r->getOriginal('annullata_il')) {
                throw new LogicException('Un protocollo annullato non si modifica.');
            }
            $ammessi = $r->isDirty('annullata_il') ? self::ANNULLAMENTO : self::VARIABILI;
            if ($vietati = array_diff(array_keys($r->getDirty()), $ammessi)) {
                throw new LogicException('Un dato essenziale del protocollo non si modifica: '.implode(', ', $vietati).'.');
            }
        });
        static::deleting(fn () => throw new LogicException('Una registrazione di protocollo non si elimina: si annulla.'));
    }

    public function documenti(): HasMany
    {
        return $this->hasMany(Documento::class)->orderByDesc('principale')->orderBy('id');
    }

    public function soggetti(): HasMany
    {
        return $this->hasMany(Soggetto::class)->orderBy('id');
    }

    public function assegnazioni(): HasMany
    {
        return $this->hasMany(Assegnazione::class)->orderBy('id');
    }

    public function variazioni(): HasMany
    {
        return $this->hasMany(Variazione::class)->orderBy('id');
    }

    public function pubblicazioni(): HasMany
    {
        return $this->hasMany(Pubblicazione::class)->orderBy('id');
    }

    public function busta(): HasOne
    {
        return $this->hasOne(Busta::class);
    }

    public function raccomandate(): HasMany
    {
        return $this->hasMany(Raccomandata::class)->orderBy('id');
    }

    /** Offerta di gara ancora in busta chiusa. */
    public function sigillata(): bool
    {
        return $this->busta && ! $this->busta->aperta_il;
    }

    public function voce(): BelongsTo
    {
        return $this->belongsTo(Voce::class);
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function emergenza(): BelongsTo
    {
        return $this->belongsTo(Emergenza::class);
    }

    public function origine(): MorphTo
    {
        return $this->morphTo();
    }

    public function fascicoli(): BelongsToMany
    {
        return $this->belongsToMany(Fascicolo::class, 'fascicolo_registrazione')->withPivot('inserita_il');
    }

    public function collegate(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'protocollo_collegamenti', 'registrazione_id', 'collegata_id')->withPivot('tipo');
    }

    public function collegateDa(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'protocollo_collegamenti', 'collegata_id', 'registrazione_id')->withPivot('tipo');
    }

    /** Collegamenti nei due sensi, dal più vecchio. */
    public function legami(): Collection
    {
        return $this->collegate->concat($this->collegateDa)->unique('id')->sortBy('id')->values();
    }

    /** Almeno sette cifre (art. 57, D.P.R. 445/2000). */
    public function getProgressivoAttribute(): string
    {
        return str_pad((string) $this->numero, 7, '0', STR_PAD_LEFT);
    }

    public function getNumeroCompletoAttribute(): string
    {
        return $this->progressivo.'/'.$this->anno;
    }

    /** Come si scrive su pagine e stampe. */
    public function getEstremiAttribute(): string
    {
        return "Prot. n. {$this->progressivo} del {$this->registrata_il->format('d/m/Y')}".($this->annullata_il ? ' (annullato)' : '');
    }

    /** Mittenti per l'entrata, destinatari per l'uscita. */
    public function getControparteAttribute(): string
    {
        $s = $this->soggetti;
        $nomi = $s->where('ruolo', $this->verso === 'entrata' ? 'mittente' : 'destinatario')->pluck('nome');

        return $nomi->take(3)->join(', ').($nomi->count() > 3 ? ' e altri '.($nomi->count() - 3) : '');
    }

    /** Codici fiscali di mittenti o destinatari, se sono persone della scuola. */
    public function getFiscaliAttribute(): string
    {
        return $this->soggetti->where('ruolo', $this->verso === 'entrata' ? 'mittente' : 'destinatario')->take(3)->map->fiscale->filter()->join(', ');
    }

    /** La riservatezza può avere una scadenza. */
    public function eRiservata(): bool
    {
        return $this->riservata && (! $this->riservata_fino || $this->riservata_fino >= today());
    }

    public function assegnataA(User $u): bool
    {
        return $this->assegnazioni->contains(fn ($a) => $a->user_id === $u->id && ! $a->tolta_il);
    }

    /** Chi l'ha inviata o a chi era diretta la risposta. */
    public function riguarda(User $u): bool
    {
        return $this->soggetti->contains('user_id', $u->id);
    }

    /** Oggetto, corrispondenti e dati della registrazione. */
    public function vede(User $u): bool
    {
        if ($u->dirigenza() || $this->assegnataA($u) || $this->riguarda($u)) {
            return true;
        }
        if ($this->eRiservata()) {
            // La segreteria deposita i documenti riservati degli studenti, ma non li rilegge.
            return $this->origine_type === (new DocumentoAlunno)->getMorphClass() ? $u->personale() && (bool) $this->origine?->vede($u) : $u->gestisceProtocollo() && $this->autore_id === $u->id && ! $this->origine_id;
        }

        return $u->gestisceProtocollo();
    }

    /** I file: valgono anche le regole che il documento ha già nel registro. */
    public function apre(User $u): bool
    {
        if (! $this->vede($u) || $this->sigillata() || $this->scartata_il) {
            return false;
        }
        if ($u->dirigenza() || $this->assegnataA($u) || $this->riguarda($u)) {
            return true;
        }
        $o = $this->origine;

        return match (true) {
            $o instanceof Richiesta => $o->riservataA($u),
            $o instanceof DocumentoAlunno => $o->vede($u),
            $o instanceof Scrutinio => $u->vedeScrutinio($o),
            $o instanceof CertificazioneCompetenze => $u->vedeScrutinio($o->scrutinio),
            default => true,
        };
    }

    public function getOrigineNomeAttribute(): ?string
    {
        return config("protocollo.tipi.{$this->tipo}.nome");
    }

    public function scopeValide(Builder $q): void
    {
        $q->whereNull('annullata_il');
    }

    /** Righe che l'utente può leggere per intero: serve a non far cercare nel testo delle riservate. */
    public function scopeLeggibili(Builder $q, User $u): void
    {
        if (! $u->dirigenza()) {
            $q->where(fn ($w) => $w->where('riservata', false)->orWhere('riservata_fino', '<', today()->format('Y-m-d'))
                ->orWhereHas('assegnazioni', fn ($a) => $a->where('user_id', $u->id)->whereNull('tolta_il')));
        }
    }

    public function scopeCerca(Builder $q, string $testo, User $u): void
    {
        $testo = trim($testo);
        $q->where(function ($w) use ($testo, $u) {
            if (preg_match('#^0*(\d{1,7})(?:/(\d{4}))?$#', $testo, $m)) {
                $w->orWhere(fn ($x) => $x->where('numero', (int) $m[1])->when($m[2] ?? null, fn ($y, $a) => $y->where('anno', (int) $a)));
            }
            $w->orWhere(function ($x) use ($testo, $u) {
                $x->leggibili($u);
                foreach (array_slice(array_filter(explode(' ', $testo)), 0, 6) as $p) {
                    $x->where(fn ($y) => $y->where('oggetto', 'like', "%$p%")->orWhere('mittente_protocollo', 'like', "%$p%")->orWhereHas('soggetti', fn ($s) => $s->where('nome', 'like', "%$p%")));
                }
            });
        });
    }

    /** Studente a cui si riferisce, se è uno solo. */
    public function alunno(): ?Alunno
    {
        $id = $this->soggetti->pluck('alunno_id')->filter()->unique();

        return $id->count() === 1 ? Alunno::find($id->first()) : null;
    }
}
