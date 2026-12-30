<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Conto dei termini in giorni: il giorno di partenza non si conta e una scadenza
 * che cade in un festivo passa al primo giorno non festivo (art. 2963 c.c.).
 * Il sabato resta un giorno utile e le chiusure della scuola non spostano nulla.
 */
class TerminiAccesso
{
    /** Domeniche e festività nazionali. Il santo patrono, diverso da comune a comune, non è considerato. */
    public static function festivo(Carbon $g): bool
    {
        if ($g->isSunday() || in_array($g->format('m-d'), ['01-01', '01-06', '04-25', '05-01', '06-02', '08-15', '11-01', '12-08', '12-25', '12-26'], true)) {
            return true;
        }
        // San Francesco d'Assisi è festa nazionale dal 2026 (L. 8 ottobre 2025, n. 151).
        if ($g->year >= 2026 && $g->format('m-d') === '10-04') {
            return true;
        }

        return $g->isSameDay(self::pasqua($g->year)->addDay());
    }

    /** Domenica di Pasqua (algoritmo di Meeus per il calendario gregoriano). */
    public static function pasqua(int $anno): Carbon
    {
        [$a, $b, $c] = [$anno % 19, intdiv($anno, 100), $anno % 100];
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return Carbon::createFromDate($anno, intdiv($n, 31), $n % 31 + 1)->startOfDay();
    }

    /** Il giorno stesso, o il primo non festivo che segue. */
    public static function utile(Carbon $g): Carbon
    {
        $g = $g->copy()->startOfDay();
        while (self::festivo($g)) {
            $g->addDay();
        }

        return $g;
    }

    /** Scadenza di un termine di tot giorni che parte da una data. */
    public static function dopo(Carbon $da, int $giorni): Carbon
    {
        return self::utile($da->copy()->startOfDay()->addDays($giorni));
    }

    /**
     * Scadenza con sospensioni: ogni periodo cominciato quando il termine correva ancora lo sposta in avanti
     * dei suoi giorni; i giorni comuni a due periodi si contano una volta sola.
     *
     * @param  iterable<array{0: Carbon, 1: Carbon}>  $sospensioni  inizio e fine
     */
    public static function conSospensioni(Carbon $da, int $giorni, iterable $sospensioni): Carbon
    {
        $fine = $da->copy()->startOfDay()->addDays($giorni);
        $contato = null;
        foreach (collect($sospensioni)->sortBy(fn ($s) => $s[0]->getTimestamp()) as [$inizio, $termine]) {
            if ($inizio->gt(self::utile($fine))) {
                break;
            }
            $da = $contato && $contato->gt($inizio) ? $contato : $inizio;
            if ($termine->gt($da)) {
                $fine->addDays((int) round($da->diffInDays($termine)));
                $contato = $termine;
            }
        }

        return self::utile($fine);
    }
}
