<?php

namespace App\Services\Giornalino;

use App\Models\Sito\Minisito;
use App\Support\TestoFormattato;
use Illuminate\Support\Arr;

/**
 * Pagine e riquadri di un numero del giornalino. Le misure sono in millimetri, i corpi in punti.
 * Quello che arriva dal browser passa sempre da pulisci(): resta solo ciò che è previsto qui.
 */
class Documento
{
    /** Larghezza e altezza del foglio. */
    public const FORMATI = ['a4' => [210, 297], 'a3' => [297, 420]];

    public const PAGINE = 40;

    public const BLOCCHI = 40;

    public const MARGINE = 12;

    private const COMUNI = ['colore' => 'c', 'sfondo' => 'c', 'bordo' => 'b'];

    /**
     * Campi di ogni riquadro. s:massimo testo semplice, h testo formattato, n:minimo:massimo:predefinito numero,
     * e:a|b scelta (la prima è predefinita), c colore, b sì o no, f immagine del minisito,
     * r parole e definizioni, g schema di un gioco, q dati di un gioco.
     */
    public const TIPI = [
        'testata' => ['titolo' => 's:200', 'sotto' => 's:200', 'sx' => 's:80', 'ce' => 's:80', 'dx' => 's:80', 'logo' => 'f', 'corpo' => 'n:12:150:60', 'font' => 'e:|lora|titillium|mono'] + self::COMUNI,
        'articolo' => ['articolo' => 'n:0:4000000000:0', 'etichetta' => 's:60', 'titolo' => 's:250', 'sommario' => 's:500', 'firma' => 's:120', 'testo' => 'h', 'file' => 'f', 'dida' => 's:250', 'posto' => 'e:sotto|sopra|colonna', 'alta' => 'n:10:300:55', 'colonne' => 'n:1:4:2', 'corpo' => 'n:6:24:9.5', 'grande' => 'n:8:90:22', 'allinea' => 'e:sinistra|giustificato'] + self::COMUNI,
        'seguito' => ['da' => 's:12', 'etichetta' => 's:120', 'colonne' => 'n:1:4:2'] + self::COMUNI,
        'testo' => ['testo' => 'h', 'colonne' => 'n:1:4:1', 'corpo' => 'n:6:120:10', 'allinea' => 'e:sinistra|centro|destra|giustificato', 'font' => 'e:|lora|titillium|mono'] + self::COMUNI,
        'immagine' => ['file' => 'f', 'adatta' => 'e:riempi|intera', 'dida' => 's:250', 'fx' => 'n:0:100:50', 'fy' => 'n:0:100:50', 'bordo' => 'b'],
        'forma' => ['forma' => 'e:riquadro|linea', 'spesso' => 'n:0:5:0.4', 'colore' => 'c', 'sfondo' => 'c'],
        'sommario' => ['titolo' => 's:100', 'corpo' => 'n:6:24:10'] + self::COMUNI,
        'cruciverba' => ['titolo' => 's:100', 'istruzioni' => 's:500', 'righe' => 'r', 'schema' => 'g', 'colonne' => 'n:1:4:2', 'corpo' => 'n:6:16:9'] + self::COMUNI,
        'parole' => ['titolo' => 's:100', 'istruzioni' => 's:500', 'elenco' => 'e:parole|definizioni|niente', 'righe' => 'r', 'schema' => 'g', 'colonne' => 'n:1:4:3', 'corpo' => 'n:6:16:9'] + self::COMUNI,
        'sudoku' => ['titolo' => 's:100', 'istruzioni' => 's:500', 'schema' => 'g', 'corpo' => 'n:6:16:9'] + self::COMUNI,
        // Gli altri giochi del minisito; per i quiz si sceglie da quale domanda a quale.
        'gioco' => ['titolo' => 's:100', 'istruzioni' => 's:500', 'genere' => 'e:quiz|nascosta|coppie|differenze|alveare|crucinumero', 'dati' => 'q', 'da' => 'n:1:40:1', 'a' => 'n:1:40:40', 'colonne' => 'n:1:4:2', 'corpo' => 'n:6:16:10'] + self::COMUNI,
        'soluzioni' => ['titolo' => 's:100', 'corpo' => 'n:6:16:9'] + self::COMUNI,
    ];

    /** @return array<string, mixed> */
    public static function pulisci(array $d, Minisito $m): array
    {
        $formato = isset(self::FORMATI[$d['formato'] ?? '']) ? $d['formato'] : 'a4';
        $file = array_flip($m->file()->immagini()->pluck('id')->all());
        $visti = [];
        $pagine = [];
        foreach (array_slice(self::lista($d['pagine'] ?? null), 0, self::PAGINE) as $p) {
            $blocchi = [];
            foreach (array_slice(self::lista($p['blocchi'] ?? null), 0, self::BLOCCHI) as $b) {
                $tipo = is_string($b['tipo'] ?? null) ? $b['tipo'] : '';
                if (isset(self::TIPI[$tipo])) {
                    $blocchi[] = ['id' => self::id($b['id'] ?? null, $visti), 'tipo' => $tipo] + self::misure($b, self::FORMATI[$formato]) + self::campi(self::TIPI[$tipo], $b, $file, $tipo);
                }
            }
            $pagine[] = ['id' => self::id($p['id'] ?? null, $visti), 'fisse' => (bool) ($p['fisse'] ?? true), 'sfondo' => self::colore($p['sfondo'] ?? null), 'blocchi' => $blocchi];
        }
        $fissa = fn ($r) => ['sx' => self::testo($r['sx'] ?? '', 120), 'ce' => self::testo($r['ce'] ?? '', 120), 'dx' => self::testo($r['dx'] ?? '', 120), 'riga' => (bool) ($r['riga'] ?? false)];

        return [
            'formato' => $formato, 'colore' => self::colore($d['colore'] ?? null) ?? '#a3123a',
            'titoli' => self::scelta($d['titoli'] ?? null, array_keys(Caratteri::FAMIGLIE)), 'testi' => self::scelta($d['testi'] ?? null, array_keys(Caratteri::FAMIGLIE)),
            'sopra' => $fissa(is_array($d['sopra'] ?? null) ? $d['sopra'] : []), 'sotto' => $fissa(is_array($d['sotto'] ?? null) ? $d['sotto'] : []),
            'pagine' => $pagine ?: [['id' => 'p1', 'fisse' => false, 'sfondo' => null, 'blocchi' => []]],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function lista(mixed $v): array
    {
        return is_array($v) ? array_values(array_filter($v, 'is_array')) : [];
    }

    private static function id(mixed $v, array &$visti): string
    {
        $id = is_string($v) && preg_match('/^[a-z0-9]{1,12}$/', $v) && ! isset($visti[$v]) ? $v : null;
        while ($id === null || isset($visti[$id])) {
            $id = 'n'.bin2hex(random_bytes(4));
        }
        $visti[$id] = true;

        return $id;
    }

    private static function numero(mixed $v, float $min, float $max, float $altrimenti): float
    {
        return is_numeric($v) && is_finite((float) $v) ? round(min($max, max($min, (float) $v)), 2) : $altrimenti;
    }

    /** Il riquadro resta sempre afferrabile: almeno un pezzo è dentro il foglio. */
    private static function misure(array $b, array $foglio): array
    {
        [$l, $a] = $foglio;

        return ['x' => self::numero($b['x'] ?? null, -$l, $l - 5, self::MARGINE), 'y' => self::numero($b['y'] ?? null, -$a, $a - 5, self::MARGINE), 'w' => self::numero($b['w'] ?? null, 5, $l * 2, 80), 'h' => self::numero($b['h'] ?? null, 1, $a * 2, 60)];
    }

    private static function testo(mixed $v, int $massimo): string
    {
        return is_scalar($v) ? mb_substr(trim(Caratteri::pulito((string) $v)), 0, $massimo) : '';
    }

    private static function colore(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : null;
    }

    private static function scelta(mixed $v, array $fra): string
    {
        return is_string($v) && in_array($v, $fra, true) ? $v : (string) $fra[0];
    }

    private static function campi(array $previsti, array $b, array $file, string $tipo): array
    {
        $dati = [];
        foreach ($previsti as $campo => $regola) {
            [$come, $resto] = explode(':', $regola, 2) + [1 => ''];
            $v = $b[$campo] ?? null;
            $dati[$campo] = match ($come) {
                's' => self::testo($v, (int) $resto),
                'h' => is_string($v) ? (string) TestoFormattato::pulisci(preg_replace('/<img\b[^>]*>/i', '', mb_substr($v, 0, 100000)), true) : '',
                'n' => self::numero($v, ...array_map('floatval', explode(':', $resto))),
                'e' => self::scelta($v, explode('|', $resto)),
                'c' => self::colore($v),
                'b' => (bool) $v,
                'f' => is_numeric($v) && isset($file[(int) $v]) ? (int) $v : null,
                'r' => array_values(array_map(fn ($r) => ['p' => self::testo($r['p'] ?? '', 24), 'd' => self::testo($r['d'] ?? '', 200)], array_slice(self::lista($v), 0, 40))),
                'q' => Gioco::pulito($dati['genere'], is_array($v) ? $v : [], $file, true),
                'g' => is_array($v) ? Giochi::schema($tipo, $v) : null,
            };
        }

        return $dati;
    }

    /** Un riquadro nuovo con i valori predefiniti. */
    public static function blocco(string $tipo, float $x, float $y, float $w, float $h, array $altro = []): array
    {
        return ['id' => 'n'.bin2hex(random_bytes(4)), 'tipo' => $tipo, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h] + $altro;
    }

    /** @return array<string, array<string, mixed>> tutti i riquadri, nell'ordine delle pagine */
    public static function riquadri(array $d): array
    {
        return Arr::keyBy(array_merge(...array_map(fn ($p) => $p['blocchi'], $d['pagine'])), 'id');
    }
}
