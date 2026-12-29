<?php

namespace App\Models;

use App\Models\Aule\Edificio;
use App\Models\Concerns\Tracciabile;
use App\Models\Inventario\Segnalazione;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Once;

/** Edificio della scuola. Classi e aule lo indicano per nome nel campo "sede". */
class Plesso extends Model
{
    use Tracciabile;

    protected $table = 'plessi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ordini' => 'array', 'ore' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Once::flush());
        static::deleted(fn () => Once::flush());
        // Il nome fa da legame: se cambia, classi e aule lo seguono.
        static::updated(function (self $p) {
            if ($p->wasChanged('nome')) {
                Classe::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
                Aula::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
                ElencoLibri::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
                Edificio::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
                Incarico::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
                Segnalazione::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
            }
        });
    }

    /** Una sede scritta in un'importazione o in un'anagrafica diventa un plesso. */
    public static function conosci(?string $sede): void
    {
        if ($sede !== null && $sede !== '') {
            self::firstOrCreate(['nome' => $sede]);
        }
    }

    public function responsabile(): BelongsTo
    {
        return $this->belongsTo(Docente::class);
    }

    public function classi(): HasMany
    {
        return $this->hasMany(Classe::class, 'sede', 'nome');
    }

    public function aule(): HasMany
    {
        return $this->hasMany(Aula::class, 'sede', 'nome');
    }

    /** @return Collection<int, OraLezione> scansione oraria di un plesso o, se non ne ha una sua, della scuola */
    public static function oreDi(?string $sede): Collection
    {
        $scuola = once(fn () => OraLezione::orderBy('numero')->get()->toBase());
        $sue = $sede ? once(fn () => self::whereNotNull('ore')->pluck('ore', 'nome')->all())[$sede] ?? null : null;

        return $sue ? collect($sue)->map(fn ($o, $i) => new OraLezione(['numero' => $i + 1] + $o))->values() : $scuola;
    }

    public function stessoEdificio(): BelongsTo
    {
        return $this->belongsTo(self::class, 'stesso_edificio_id');
    }

    /** Nome uguale per tutti i plessi dello stesso edificio o cortile: fra loro ci si sposta senza un'ora libera e si condividono i locali. */
    public static function luogo(?string $sede): ?string
    {
        $luoghi = once(function () {
            $plessi = self::orderBy('id')->get(['id', 'nome', 'stesso_edificio_id']);
            $di = $plessi->pluck('id', 'id')->all();
            foreach ($plessi->whereNotNull('stesso_edificio_id') as $p) {
                [$a, $b] = [$di[$p->id], $di[$p->stesso_edificio_id]];
                $di = array_map(fn ($x) => $x === $a ? $b : $x, $di);
            }

            return $plessi->mapWithKeys(fn ($p) => [$p->nome => $plessi->firstWhere('id', $di[$p->id])->nome])->all();
        });

        return $sede ? $luoghi[$sede] ?? $sede : null;
    }

    /** Una sede non indicata va bene con tutte. */
    public static function vicini(?string $a, ?string $b): bool
    {
        return ! $a || ! $b || self::luogo($a) === self::luogo($b);
    }

    /** Il plesso, se ha una scansione oraria propria; altrimenti vale quella della scuola. */
    public static function orologio(?string $sede): string
    {
        return $sede && isset(once(fn () => self::whereNotNull('ore')->pluck('id', 'nome')->all())[$sede]) ? $sede : '';
    }

    /** Vero se le due ore di lezione cadono nello stesso momento, anche quando i plessi cominciano e finiscono le ore in orari diversi. */
    public static function accavalla(?string $a, int $ora, ?string $b, int $altra): bool
    {
        if ($ora === $altra) {
            return true;
        }
        if (self::orologio($a) === self::orologio($b)) {
            return false;
        }
        [$x, $y] = [self::oreDi($a)->firstWhere('numero', $ora), self::oreDi($b)->firstWhere('numero', $altra)];

        return $x && $y && substr($x->inizio, 0, 5) < substr($y->fine, 0, 5) && substr($y->inizio, 0, 5) < substr($x->fine, 0, 5);
    }

    /** @return array<string, string> nomi fra cui scegliere, più quello già indicato */
    public static function scelte(?string $altro = null): array
    {
        $nomi = self::orderBy('nome')->pluck('nome')->all();

        return array_combine($nomi, $nomi) + ($altro ? [$altro => $altro] : []);
    }
}
