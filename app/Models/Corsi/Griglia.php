<?php

namespace App\Models\Corsi;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Griglia di valutazione riusabile: criteri in riga, livelli in colonna.
 * Un compito ne conserva una copia, così le correzioni già fatte non cambiano se la griglia viene modificata.
 */
class Griglia extends Model
{
    public const LIVELLI = [['nome' => 'Iniziale', 'punti' => 1], ['nome' => 'Base', 'punti' => 2], ['nome' => 'Intermedio', 'punti' => 3], ['nome' => 'Avanzato', 'punti' => 4]];

    protected $table = 'corso_griglie';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dati' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Parte del punteggio raggiunta, da 0 a 1; null finché non si è scelto un livello per ogni criterio. */
    public static function parte(array $griglia, ?array $scelti): ?float
    {
        $massimo = max(array_column($griglia['livelli'], 'punti')) * count($griglia['criteri']);
        $punti = 0;
        foreach (array_keys($griglia['criteri']) as $i) {
            if (! isset($scelti[$i], $griglia['livelli'][$scelti[$i]])) {
                return null;
            }
            $punti += $griglia['livelli'][$scelti[$i]]['punti'];
        }

        return $massimo > 0 ? $punti / $massimo : null;
    }
}
