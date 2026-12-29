<?php

namespace App\Services\Giua;

use App\Services\Importazione\Analisi;

/**
 * Nello scrutinio giua@school salva un numero il cui significato dipende dal tipo di materia: per la religione
 * sta per un giudizio, e il valore più basso di ogni scala vuol dire "non classificato".
 * Le scale si leggono dalla configurazione della scuola; senza, valgono quelle di partenza.
 */
class Scale
{
    private const GIUDIZI = ['insufficiente' => 5, 'mediocre' => 5, 'scarso' => 5, 'sufficiente' => 6, 'discreto' => 7, 'buono' => 8, 'distinto' => 9, 'ottimo' => 10];

    /** @return array<string, array<int, string>> per tipo di materia: N normale, R religione, E educazione civica, C condotta */
    public static function leggi(array $configurazione): array
    {
        $diPartenza = [
            'N' => [0 => 'NC'] + array_combine(range(1, 10), range(1, 10)),
            'E' => [2 => 'NC'] + array_combine(range(3, 10), range(3, 10)),
            'C' => [4 => 'NC'] + array_combine(range(5, 10), range(5, 10)),
            'R' => array_combine(range(20, 27), ['NC', 'Insufficiente', 'Mediocre', 'Sufficiente', 'Discreto', 'Buono', 'Distinto', 'Ottimo']),
        ];
        foreach ($diPartenza as $tipo => $scala) {
            $sua = Archivio::elenco($configurazione["voti_finali_$tipo"] ?? null);
            if (is_string($sua['valori'] ?? null) && is_string($sua['votiAbbr'] ?? null)) {
                $valori = str_getcsv($sua['valori'], ',', '"', '');
                $nomi = str_getcsv($sua['votiAbbr'], ',', '"', '');
                if (count($valori) === count($nomi) && count($valori) > 1) {
                    $diPartenza[$tipo] = array_combine(array_map('intval', $valori), $nomi);
                }
            }
        }

        return $diPartenza;
    }

    /** @return array{0: ?int, 1: bool} voto da 1 a 10 e "non classificato" */
    public static function voto(array $scale, ?string $tipo, ?string $numero): array
    {
        if (! is_numeric($numero)) {
            return [null, false];
        }
        $nome = (string) ($scale[isset($scale[$tipo]) ? $tipo : 'N'][(int) $numero] ?? '');
        if (strtoupper($nome) === 'NC') {
            return [null, true];
        }
        $voto = is_numeric($nome) ? (int) $nome : (self::GIUDIZI[Analisi::chiave($nome)] ?? null);

        return [$voto >= 1 && $voto <= 10 ? $voto : null, false];
    }
}
