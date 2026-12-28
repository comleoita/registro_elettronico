<?php

namespace App\Models;

use App\Models\Aule\Edificio;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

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
        // Il nome fa da legame: se cambia, classi e aule lo seguono.
        static::updated(function (self $p) {
            if ($p->wasChanged('nome')) {
                Classe::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
                Aula::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
                ElencoLibri::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
                Edificio::where('sede', $p->getPrevious()['nome'])->update(['sede' => $p->nome]);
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

    /** @return array<string, string> nomi fra cui scegliere, più quello già indicato */
    public static function scelte(?string $altro = null): array
    {
        $nomi = self::orderBy('nome')->pluck('nome')->all();

        return array_combine($nomi, $nomi) + ($altro ? [$altro => $altro] : []);
    }
}
