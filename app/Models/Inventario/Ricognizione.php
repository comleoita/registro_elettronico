<?php

namespace App\Models\Inventario;

use App\Casts\Giorno;
use App\Models\Concerns\Protocollabile;
use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** Controllo materiale dei beni: ogni cinque anni, per il rinnovo ogni dieci, o quando cambia il DSGA. */
class Ricognizione extends Model
{
    use Protocollabile, Tracciabile;

    public const TIPI = ['periodica' => 'Ricognizione dei beni', 'rinnovo' => 'Rinnovo degli inventari', 'consegne' => 'Passaggio di consegne fra DSGA'];

    /** Chi interviene al passaggio di consegne (art. 30, c. 5). */
    public const INTERVENUTI = ['cessante' => 'DSGA che lascia', 'subentrante' => 'DSGA che subentra', 'dirigente' => 'Dirigente scolastico', 'presidente' => 'Presidente del Consiglio d\'istituto'];

    protected $table = 'inventario_ricognizioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'chiusa_il' => Giorno::class, 'cessazione_il' => Giorno::class, 'commissione' => 'array', 'intervenuti' => 'array'];
    }

    /** Una ricognizione chiusa resta com'è. */
    protected static function booted(): void
    {
        $vieta = fn (self $x) => $x->getOriginal('chiusa_il') ? throw new LogicException('Una ricognizione chiusa non si modifica.') : null;
        static::updating($vieta);
        static::deleting($vieta);
    }

    public function rilievi(): HasMany
    {
        return $this->hasMany(Rilievo::class);
    }
}
