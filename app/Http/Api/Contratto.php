<?php

namespace App\Http\Api;

use InvalidArgumentException;

/**
 * Descrizione unica delle API. Ogni file in routes/api elenca le rotte di un gruppo con permesso, dati in arrivo e
 * risposta: da qui nascono sia le rotte sia la descrizione OpenAPI, che quindi non possono dire cose diverse.
 *
 * Tipi: int, num, str, bool, data (AAAA-MM-GG), dataora (ISO 8601), ora (OO:MM), html, url, email, file, libero.
 * "?" dopo il tipo: può essere null. "*": obbligatorio nei dati in arrivo. "[tipo]": elenco. "@Nome": schema.
 * "str(a,b)": solo quei valori. Dopo il primo spazio si può scrivere una spiegazione.
 */
class Contratto
{
    public const PREFISSO = 'api/v1';

    private const FORMATI = [
        'int' => ['type' => 'integer'], 'num' => ['type' => 'number'], 'str' => ['type' => 'string'], 'bool' => ['type' => 'boolean'],
        'data' => ['type' => 'string', 'format' => 'date'], 'dataora' => ['type' => 'string', 'format' => 'date-time'], 'ora' => ['type' => 'string', 'pattern' => '^[0-2][0-9]:[0-5][0-9]$', 'examples' => ['08:00']],
        'html' => ['type' => 'string', 'contentMediaType' => 'text/html'], 'url' => ['type' => 'string', 'format' => 'uri'], 'email' => ['type' => 'string', 'format' => 'email'], 'file' => ['type' => 'string', 'format' => 'binary'], 'libero' => [],
    ];

    private static ?array $gruppi = null;

    /** @return array<string, array> gruppi nell'ordine indicato da ciascuno */
    public static function gruppi(): array
    {
        return self::$gruppi ??= collect(glob(base_path('routes/api/*.php')))->mapWithKeys(fn ($f) => [basename($f, '.php') => require $f])->sortBy('ordine')->all();
    }

    /** @return list<array> */
    public static function rotte(): array
    {
        $tutte = [];
        foreach (self::gruppi() as $nome => $g) {
            foreach ($g['rotte'] as $chiave => $r) {
                [$metodo, $percorso] = explode(' ', $chiave, 2);
                $tutte[] = $r + ['gruppo' => $nome, 'metodo' => $metodo, 'percorso' => $percorso, 'permesso' => $r[0], 'azione' => $r[1], 'titolo' => $r[2], 'nome' => 'api.'.$nome.'.'.($r['chiave'] ?? $r[1][1]),
                    'query' => [], 'corpo' => [], 'risposta' => $metodo === 'GET' ? null : '@Esito', 'pagine' => false, 'scarica' => null, 'testi' => [], 'note' => '', 'modulo' => $g['modulo'] ?? null];
            }
        }

        return $tutte;
    }

    /** @return array<string, array<string, string>> */
    public static function schemi(): array
    {
        return array_merge(['Esito' => ['messaggio' => 'str Testo da mostrare alla persona', 'id' => 'int? Numero dell\'elemento creato o modificato', 'avvisi' => '[str] Ciò che non è andato a buon fine, se l\'operazione è riuscita solo in parte']],
            ...array_values(array_map(fn ($g) => $g['schemi'] ?? [], self::gruppi())));
    }

    /** @return array{tipo: string, nullo: bool, obbligatorio: bool, testo: string} */
    public static function leggi(string $voce): array
    {
        [$tipo, $testo] = explode(' ', $voce, 2) + [1 => ''];
        $obbligatorio = str_ends_with($tipo, '*');
        $tipo = rtrim($tipo, '*');
        $nullo = str_ends_with($tipo, '?');

        return ['tipo' => $nullo ? substr($tipo, 0, -1) : $tipo, 'nullo' => $nullo, 'obbligatorio' => $obbligatorio, 'testo' => $testo];
    }

    // --- Descrizione

    /** Schema JSON di un tipo. */
    public static function schema(string $voce): array
    {
        $v = self::leggi($voce);
        $t = $v['tipo'];
        if (str_starts_with($t, '[')) {
            $s = ['type' => 'array', 'items' => (object) self::schema(substr($t, 1, -1))];
        } elseif (str_starts_with($t, '@')) {
            $s = ['$ref' => '#/components/schemas/'.substr($t, 1)];
        } elseif (preg_match('/^(\w+)\((.+)\)$/', $t, $m)) {
            $s = self::FORMATI[$m[1]] + ['enum' => explode(',', $m[2])];
        } else {
            $s = self::FORMATI[$t] ?? throw new InvalidArgumentException("Tipo sconosciuto: $voce");
        }
        if ($v['nullo'] && $s) {
            if (isset($s['$ref'])) {
                $s = ['anyOf' => [$s, ['type' => 'null']]];
            } else {
                $s['type'] = [$s['type'], 'null'];
                if (isset($s['enum'])) {
                    $s['enum'][] = null;
                }
            }
        }

        return $v['testo'] !== '' ? $s + ['description' => $v['testo']] : $s;
    }

    // --- Controllo, usato dai test: la risposta deve avere esattamente i campi dichiarati

    /** @return string[] differenze fra il valore e il tipo dichiarato */
    public static function differenze(mixed $valore, string $voce, string $dove = 'dati'): array
    {
        $v = self::leggi($voce);
        $t = $v['tipo'];
        if ($valore === null) {
            return $v['nullo'] || $t === 'libero' ? [] : ["$dove: non può essere null"];
        }
        if (str_starts_with($t, '[')) {
            if (! is_array($valore) || ! array_is_list($valore)) {
                return ["$dove: doveva essere un elenco"];
            }

            return array_merge([], ...array_map(fn ($x, $i) => self::differenze($x, substr($t, 1, -1), "{$dove}[$i]"), $valore, array_keys($valore)));
        }
        if (str_starts_with($t, '@')) {
            $campi = self::schemi()[substr($t, 1)] ?? throw new InvalidArgumentException("Schema sconosciuto: $t");
            if (! is_array($valore)) {
                return ["$dove: doveva essere un oggetto"];
            }
            $d = [];
            if ($troppi = array_diff_key($valore, $campi)) {
                $d[] = "$dove: campi non dichiarati ".implode(', ', array_keys($troppi));
            }
            if ($mancano = array_diff_key($campi, $valore)) {
                $d[] = "$dove: mancano ".implode(', ', array_keys($mancano));
            }

            return array_merge($d, ...array_values(array_map(fn ($k) => self::differenze($valore[$k], $campi[$k], "$dove.$k"), array_keys(array_intersect_key($campi, $valore)))));
        }
        $base = preg_match('/^(\w+)\((.+)\)$/', $t, $m) ? $m[1] : $t;
        $giusto = match ($base) {
            'int' => is_int($valore), 'num' => is_int($valore) || is_float($valore), 'bool' => is_bool($valore), 'libero' => true,
            'data' => is_string($valore) && preg_match('/^\d{4}-\d\d-\d\d$/', $valore), 'dataora' => is_string($valore) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(Z|[+-]\d\d:\d\d)$/', $valore),
            'ora' => is_string($valore) && preg_match('/^\d\d:\d\d$/', $valore), 'str', 'html', 'url', 'email' => is_string($valore),
            default => throw new InvalidArgumentException("Tipo sconosciuto: $voce"),
        } && (! isset($m[2]) || in_array($valore, explode(',', $m[2]), true));

        return $giusto ? [] : ["$dove: ".json_encode($valore)." non è di tipo $t"];
    }
}
