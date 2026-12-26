<?php

namespace App\Support;

use Illuminate\Support\Collection;

class Valutazione
{
    /** Converte "7+", "6-", "7½", "7,5" in numero. Restituisce null se il testo non è un voto valido (1-10). */
    public static function interpreta(string $testo): ?float
    {
        $t = str_replace([' ', ','], ['', '.'], trim($testo));
        if (! preg_match('/^(\d{1,2})(\.\d{1,2}|[+\-½])?$/u', $t, $m)) {
            return null;
        }
        $v = (float) $m[1];
        $v += match ($m[2] ?? '') {
            '' => 0, '+' => 0.25, '-' => -0.25, '½' => 0.5, default => (float) $m[2],
        };

        return $v >= 1 && $v <= 10 ? $v : null;
    }

    public static function formatta(int|float|null $v, string $ordine = 'secondo_grado'): string
    {
        if ($v === null) {
            return '';
        }
        if ($ordine === 'primaria') {
            return config('registro.giudizi_primaria')[max(5, min(10, self::arrotonda($v)))];
        }
        $intero = (int) floor($v);

        return match (round($v - $intero, 2)) {
            0.0 => (string) $intero,
            0.25 => $intero.'+',
            0.5 => $intero.'½',
            0.75 => ($intero + 1).'-',
            default => str_replace('.', ',', rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.')),
        };
    }

    /** Valori selezionabili in sede di scrutinio: [valore => etichetta]. */
    public static function scala(string $ordine, string $tipoMateria = 'ordinaria'): array
    {
        return match (true) {
            in_array($tipoMateria, ['irc', 'alternativa'], true) => config('registro.giudizi_irc'),
            $ordine === 'primaria' => config('registro.giudizi_primaria'),
            default => array_combine(range(10, 1), range(10, 1)),
        };
    }

    /** Valutazione di scrutinio come va mostrata: voto, oppure giudizio per la primaria e per la religione. */
    public static function finale(?int $v, string $ordine, string $tipoMateria, bool $sigla = false): string
    {
        if ($v !== null && in_array($tipoMateria, ['irc', 'alternativa'], true)) {
            return config($sigla ? 'registro.sigle_irc' : 'registro.giudizi_irc')[max(5, min(10, $v))];
        }

        return self::formatta($v, $ordine);
    }

    /** Media pesata dei soli voti numerici con peso maggiore di zero e non recuperati. */
    public static function media(Collection $voti): ?float
    {
        $utili = $voti->filter(fn ($v) => $v->valore !== null && $v->peso > 0 && ! $v->recuperato);
        $pesi = $utili->sum('peso');

        return $pesi > 0 ? round($utili->sum(fn ($v) => $v->valore * $v->peso) / $pesi, 2) : null;
    }

    /** Media come va mostrata: numero, oppure giudizio per la primaria, la religione e l'attività alternativa. */
    public static function mediaTesto(?float $media, string $ordine, string $tipoMateria = 'ordinaria'): string
    {
        return $media === null || isset(self::scala($ordine, $tipoMateria)[1]) ? self::numero($media) : self::finale(self::arrotonda($media), $ordine, $tipoMateria);
    }

    /** Arrotondamento della proposta di voto: decimali da 0,5 in su all'intero superiore. */
    public static function arrotonda(int|float|null $media): ?int
    {
        return $media === null ? null : (int) floor($media + 0.5);
    }

    /** Vero se il valore, come viene mostrato, è sotto la sufficienza: un giudizio si arrotonda, un voto no. */
    public static function insufficiente(?float $v, string $ordine, string $tipoMateria = 'ordinaria'): bool
    {
        return $v !== null && (isset(self::scala($ordine, $tipoMateria)[1]) ? $v : self::arrotonda($v)) < 6;
    }

    public static function numero(int|float|null $v, int $decimali = 2): string
    {
        return $v === null ? '-' : number_format($v, $decimali, ',', '');
    }
}
