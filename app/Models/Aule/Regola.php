<?php

namespace App\Models\Aule;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Regola per disporre le classi nelle aule. Quelle obbligatorie non si violano mai, le altre hanno un peso da 1 a 5. */
class Regola extends Model
{
    use Tracciabile;

    /** Regole sempre presenti: si accendono e si spengono, non si eliminano. */
    public const BASE = ['capienza' => 'Gli alunni non superano i posti dell\'aula', 'sede' => 'Ogni classe resta nel suo plesso', 'conserva' => 'Le classi tengono l\'aula che hanno già'];

    /** Tipo => nome nell'elenco, serve scegliere le classi, le altre classi, i luoghi. */
    public const TIPI = [
        'dentro' => ['Queste classi stanno in…', true, false, true],
        'riservato' => ['Luogo riservato a queste classi', true, false, true],
        'fuori' => ['Queste classi non stanno in…', true, false, true],
        'vicine' => ['Queste classi stanno vicine tra loro', true, false, false],
        'lontane' => ['Queste classi stanno lontane da altre', true, true, false],
        'vicino_a' => ['Queste classi stanno vicino a…', true, false, true],
        'accessibile' => ['Queste classi vanno dove si arriva senza scale', true, false, false],
    ];

    public const PESI = [1 => 'Poco', 2 => 'Abbastanza', 3 => 'Molto', 4 => 'Moltissimo', 5 => 'Quasi sempre'];

    protected $table = 'aule_regole';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['parametri' => 'array', 'obbligatoria' => 'boolean', 'attiva' => 'boolean', 'peso' => 'integer'];
    }

    /** @return list<string> scelte fatte per "chi", "altri" o "dove" */
    public function scelte(string $campo): array
    {
        return $this->parametri[$campo] ?? [];
    }

    public function base(): bool
    {
        return isset(self::BASE[$this->tipo]);
    }
}
