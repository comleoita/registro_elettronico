<?php

namespace App\Models;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Libro extends Model
{
    use Tracciabile;

    /** Tipologie dell'allegato al D.M. 781/2013: da queste dipende la riduzione del tetto di spesa. */
    public const VERSIONI = ['carta' => 'Carta con contenuti digitali integrativi (tipo a)', 'mista' => 'Carta e digitale con contenuti integrativi (tipo b)', 'digitale' => 'Solo digitale con contenuti integrativi (tipo c)'];

    protected $table = 'libri';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['prezzo' => 'float', 'copertina_cercata_il' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Il prezzo si corregge anche nelle proposte; quelli già deliberati restano com'erano.
        static::updated(function (self $l) {
            if ($l->wasChanged('prezzo')) {
                Adozione::where('libro_id', $l->id)->whereHas('elenco', fn ($q) => $q->where('stato', '!=', 'deliberata'))->update(['prezzo' => $l->prezzo]);
            }
        });
        static::deleted(fn (self $l) => $l->copertina ? Storage::delete($l->copertina) : null);
    }

    public function adozioni(): HasMany
    {
        return $this->hasMany(Adozione::class);
    }

    public function scopeCerca(Builder $q, ?string $testo): void
    {
        foreach (array_filter(explode(' ', trim((string) $testo))) as $p) {
            $q->where(fn ($w) => $w->where('titolo', 'like', "%$p%")->orWhere('autori', 'like', "%$p%")->orWhere('editore', 'like', "%$p%")->orWhere('isbn', 'like', str_replace('-', '', $p).'%'));
        }
    }

    /** Le famiglie e i visitatori non modificano mai il catalogo; un docente solo i libri che ha inserito lui. */
    public function modificabileDa(User $u): bool
    {
        return $u->gestione() || $this->creato_da === $u->id;
    }

    /** Codice di 13 cifre, anche a partire da uno di 10; null se la cifra di controllo non torna. */
    public static function isbn(?string $v): ?string
    {
        $v = strtoupper(preg_replace('/[^0-9Xx]/', '', (string) $v));
        if (preg_match('/^\d{9}[\dX]$/', $v)) {
            $somma = 0;
            foreach (str_split($v) as $i => $c) {
                $somma += (10 - $i) * ($c === 'X' ? 10 : (int) $c);
            }
            if ($somma % 11 !== 0) {
                return null;
            }
            $v = '978'.substr($v, 0, 9);

            return $v.self::controllo($v);
        }

        return preg_match('/^97[89]\d{10}$/', $v) && (int) $v[12] === self::controllo($v) ? $v : null;
    }

    private static function controllo(string $v): int
    {
        $somma = 0;
        for ($i = 0; $i < 12; $i++) {
            $somma += (int) $v[$i] * ($i % 2 ? 3 : 1);
        }

        return (10 - $somma % 10) % 10;
    }
}
