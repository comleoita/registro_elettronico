<?php

namespace App\Models;

use App\Casts\Giorno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Chiusura extends Model
{
    protected $table = 'chiusure';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dal' => Giorno::class, 'al' => Giorno::class];
    }

    public static function sospesa(Carbon $giorno): bool
    {
        $g = $giorno->format('Y-m-d');

        return self::where('dal', '<=', $g)->where('al', '>=', $g)->exists();
    }

    /** Primo giorno dopo quello indicato in cui la scuola è aperta. */
    public static function prossimaLezione(?Carbon $da = null, bool $sabato = true): Carbon
    {
        $g = ($da ?? today())->copy()->addDay();
        while ($g->isSunday() || (! $sabato && $g->isSaturday()) || self::sospesa($g)) {
            $g->addDay();
        }

        return $g;
    }
}
