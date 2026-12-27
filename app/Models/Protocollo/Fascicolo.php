<?php

namespace App\Models\Protocollo;

use App\Casts\Giorno;
use App\Models\Alunno;
use App\Models\Concerns\Tracciabile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** Fascicolo documentale: di uno studente, di una persona della scuola, di una classe, di un affare o serie annuale. */
class Fascicolo extends Model
{
    use Tracciabile;

    protected $table = 'fascicoli';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['aperto_il' => Giorno::class, 'chiuso_il' => Giorno::class, 'riservato' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $f) {
            if ($f->registrazioni()->exists() || $f->sottofascicoli()->exists()) {
                throw new LogicException('Un fascicolo che contiene documenti non si elimina.');
            }
        });
    }

    public function genitore(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    public function sottofascicoli(): HasMany
    {
        return $this->hasMany(self::class, 'genitore_id')->orderBy('codice');
    }

    public function soggetto(): MorphTo
    {
        return $this->morphTo();
    }

    public function voce(): BelongsTo
    {
        return $this->belongsTo(Voce::class);
    }

    public function responsabile(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** In ordine di registrazione. */
    public function registrazioni(): BelongsToMany
    {
        return $this->belongsToMany(Registrazione::class, 'fascicolo_registrazione')->withPivot('inserita_il')->orderBy('anno')->orderBy('numero');
    }

    public function getNomeAttribute(): string
    {
        return "{$this->oggetto} ({$this->codice})";
    }

    /** Codice fiscale della persona; se manca, per gli studenti data di nascita e classe. */
    public function getPrecisazioneAttribute(): string
    {
        return self::precisa($this->soggetto);
    }

    public static function precisa(?Model $p): string
    {
        return match (true) {
            $p instanceof Alunno => $p->codice_fiscale ?: implode(', ', array_filter([$p->data_nascita ? 'nascita '.$p->data_nascita->format('d/m/Y') : null, $p->classe?->nome])),
            $p instanceof User => (string) $p->fiscale(),
            default => '',
        };
    }

    /** I documenti dentro il fascicolo restano soggetti ciascuno alle proprie regole. */
    public function vede(User $u): bool
    {
        return $u->dirigenza() || $this->responsabile_id === $u->id || ($u->gestisceProtocollo() && ! $this->riservato);
    }

    public function scopeVisibili(Builder $q, User $u): void
    {
        if (! $u->dirigenza()) {
            $q->where(fn ($w) => $w->where('riservato', false)->orWhere('responsabile_id', $u->id));
        }
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['descrizione', 'created_at', 'updated_at']));
    }
}
