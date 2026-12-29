<?php

namespace App\Models\Magazzino;

use App\Casts\Giorno;
use App\Models\Aula;
use App\Models\Concerns\Tracciabile;
use App\Models\Inventario\Registro;
use App\Models\Inventario\Variazione;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/** Bene durevole della scuola. Oltre la soglia va iscritto nell'inventario (art. 31, D.I. 129/2018); non si cancella: si dismette o si scarica. */
class Bene extends Model
{
    use Tracciabile;

    /** Oltre questo valore, IVA compresa, il bene va iscritto nell'inventario (art. 31, c. 5, D.I. 129/2018). */
    public const SOGLIA = 200;

    public const STATI = ['nuovo' => 'Nuovo', 'buono' => 'Buono', 'usurato' => 'Usurato', 'guasto' => 'Guasto', 'mancante' => 'Non trovato'];

    /** Dati che, dopo l'iscrizione in inventario, cambiano solo con una scrittura del servizio Inventario. */
    public const BLOCCATI = ['nome', 'seriale', 'quantita', 'valore', 'valore_iniziale', 'provenienza', 'titolo_provenienza', 'universalita', 'dettagli', 'acquistato_il', 'registro_id', 'numero_inventario', 'inventariato_il', 'dismesso_il'];

    private static bool $sbloccati = false;

    protected $table = 'magazzino_beni';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $b) {
            if (! self::$sbloccati && $b->getOriginal('registro_id') && $b->isDirty(self::BLOCCATI)) {
                throw new LogicException('I dati di un bene inventariato cambiano solo con una scrittura d\'inventario.');
            }
        });
        static::deleting(fn (self $b) => $b->registro_id ? throw new LogicException('Un bene inventariato non si cancella.') : null);
    }

    /** Solo per il servizio Inventario. */
    public static function sbloccati(callable $fai): mixed
    {
        [$prima, self::$sbloccati] = [self::$sbloccati, true];
        try {
            return $fai();
        } finally {
            self::$sbloccati = $prima;
        }
    }

    protected function casts(): array
    {
        return ['numero' => 'integer', 'valore' => 'decimal:2', 'acquistato_il' => Giorno::class, 'dismesso_il' => Giorno::class, 'inventariato_il' => Giorno::class, 'quantita' => 'integer', 'valore_iniziale' => 'decimal:2', 'dettagli' => 'array'];
    }

    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    /** Inventario in cui è iscritto, se lo è. */
    public function registro(): BelongsTo
    {
        return $this->belongsTo(Registro::class);
    }

    public function variazioni(): HasMany
    {
        return $this->hasMany(Variazione::class)->orderBy('id');
    }

    public function affidati(): HasMany
    {
        return $this->hasMany(BeneAffidato::class)->orderByDesc('id');
    }

    /** Affidamento in corso, se c'è. */
    public function aperto(): HasOne
    {
        return $this->hasOne(BeneAffidato::class, 'aperto_id');
    }

    public function getCodiceAttribute(): string
    {
        return 'B-'.str_pad((string) $this->numero, 5, '0', STR_PAD_LEFT);
    }

    public function getDoveAttribute(): string
    {
        return implode(', ', array_filter([$this->aula?->nome, $this->posto]));
    }

    public function daInventario(): bool
    {
        return ! $this->registro_id && ! $this->dismesso_il && $this->valore !== null && (float) $this->valore > self::SOGLIA;
    }

    /** Chi gestisce il magazzino, oppure la persona a cui è affidato adesso. */
    public function visibileA(User $u): bool
    {
        return $u->gestisceMagazzino() || ($u->usaMagazzino() && $this->aperto?->affidamento->user_id === $u->id);
    }

    public function scopeCerca(Builder $q, ?string $testo): void
    {
        foreach (preg_split('/\s+/', trim((string) $testo), -1, PREG_SPLIT_NO_EMPTY) as $p) {
            $numero = preg_match('/^(?:B\W?)?0*(\d{1,9})$/i', $p, $m) ? (int) $m[1] : null;
            $q->where(fn ($w) => $w->where('nome', 'like', "%$p%")->orWhere('categoria', 'like', "%$p%")->orWhere('posto', 'like', "%$p%")->orWhere('seriale', 'like', "%$p%")
                ->orWhereHas('aula', fn ($a) => $a->where('nome', 'like', "%$p%"))->orWhereHas('aperto.affidamento', fn ($a) => $a->where('persona', 'like', "%$p%"))
                ->when($numero, fn ($x) => $x->orWhere('numero', $numero)));
        }
    }
}
