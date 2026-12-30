<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Giorni lavorativi degli uffici: dal lunedì al venerdì, senza le feste nazionali. */
class GiorniLavorativi
{
    private const FESTE = ['01-01', '01-06', '04-25', '05-01', '06-02', '08-15', '11-01', '12-08', '12-25', '12-26'];

    public static function festa(CarbonInterface $g): bool
    {
        if (in_array($g->format('m-d'), self::FESTE, true) || ($g->year >= 2026 && $g->format('m-d') === '10-04')) {
            return true;
        }

        // Pasquetta: easter_days conta i giorni dal 21 marzo.
        return $g->isSameDay(Carbon::create($g->year, 3, 21)->addDays(easter_days($g->year) + 1));
    }

    public static function lavora(CarbonInterface $g): bool
    {
        return ! $g->isWeekend() && ! self::festa($g);
    }

    /** Quanti ne sono passati dopo il primo giorno, compreso l'ultimo. */
    public static function passati(CarbonInterface $dal, ?CarbonInterface $al = null): int
    {
        $g = Carbon::parse($dal)->startOfDay();
        $al = Carbon::parse($al ?? now())->startOfDay();
        // Oltre un anno il conto esatto non serve più.
        for ($n = 0, $i = 0; $g < $al && $i < 370; $i++) {
            $g->addDay();
            $n += self::lavora($g) ? 1 : 0;
        }

        return $n;
    }
}
