<?php

namespace App\Models\Mensa;

use App\Models\Concerns\Tracciabile;
use Illuminate\Database\Eloquent\Model;

/** Menu di un giorno di una settimana della rotazione. */
class Piatto extends Model
{
    use Tracciabile;

    /** Le sostanze dell'allegato II del Regolamento (UE) 1169/2011. */
    public const ALLERGENI = [
        'glutine' => 'Cereali con glutine', 'crostacei' => 'Crostacei', 'uova' => 'Uova', 'pesce' => 'Pesce', 'arachidi' => 'Arachidi', 'soia' => 'Soia', 'latte' => 'Latte',
        'frutta_guscio' => 'Frutta a guscio', 'sedano' => 'Sedano', 'senape' => 'Senape', 'sesamo' => 'Sesamo', 'solfiti' => 'Anidride solforosa e solfiti', 'lupini' => 'Lupini', 'molluschi' => 'Molluschi',
    ];

    protected $table = 'mensa_menu';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['allergeni' => 'array'];
    }

    public function getNomiAllergeniAttribute(): string
    {
        return collect($this->allergeni)->map(fn ($a) => mb_strtolower(self::ALLERGENI[$a] ?? $a))->join(', ');
    }
}
