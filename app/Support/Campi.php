<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Campi composti dalla scuola per moduli e consultazioni: struttura, controllo delle risposte e lettura. */
class Campi
{
    public const MODULO = ['testo' => 'Testo', 'area' => 'Testo lungo', 'numero' => 'Numero', 'data' => 'Data', 'ora' => 'Ora', 'scelta' => 'Scelta singola', 'multipla' => 'Scelta multipla', 'sino' => 'Sì o no', 'dichiarazione' => 'Dichiarazione da accettare'];

    public const CONSULTAZIONE = ['scelta' => 'Scelta singola', 'multipla' => 'Scelta multipla', 'scala5' => 'Scala da 1 a 5', 'scala10' => 'Scala da 1 a 10', 'area' => 'Testo libero'];

    private const CON_OPZIONI = ['scelta', 'multipla'];

    /** Regole per i campi in arrivo dal costruttore. */
    public static function regole(string $nome, array $tipi): array
    {
        return [
            $nome => 'nullable|array|max:40', "$nome.*" => 'array', "$nome.*.id" => 'nullable|string|max:12', "$nome.*.tipo" => ['required', Rule::in(array_keys($tipi))], "$nome.*.etichetta" => 'nullable|string|max:500',
            "$nome.*.opzioni" => 'nullable|string|max:3000', "$nome.*.obbligatorio" => 'nullable|boolean', "$nome.*.registro" => 'nullable|boolean',
        ];
    }

    /**
     * Campi nell'ordine in cui sono stati inviati. Le righe senza domanda si scartano; un campo esistente
     * conserva il proprio codice e quelli fissi non si possono togliere né cambiare.
     *
     * @return array{0: list<array>, 1: ?string} campi ed eventuale errore
     */
    public static function componi(array $inviati, array $attuali = []): array
    {
        $attuali = collect(self::normalizza($attuali))->keyBy('id');
        $campi = [];
        foreach ($inviati as $c) {
            $prima = $attuali->get($c['id'] ?? '');
            if ($prima && isset($campi[$prima['id']])) {
                $prima = null;
            }
            if ($prima && $prima['fisso']) {
                $campi[$prima['id']] = $prima;

                continue;
            }
            $etichetta = trim((string) ($c['etichetta'] ?? ''));
            if ($etichetta === '') {
                continue;
            }
            $opzioni = array_values(array_unique(array_filter(array_map(fn ($o) => mb_substr(trim($o), 0, 150), preg_split('/\R/u', (string) ($c['opzioni'] ?? ''))), fn ($o) => $o !== '')));
            if (in_array($c['tipo'], self::CON_OPZIONI, true) && (count($opzioni) < 2 || count($opzioni) > 40)) {
                return [[], "Scrivi da 2 a 40 risposte, una per riga, per \"$etichetta\"."];
            }
            $id = $prima['id'] ?? 'c'.Str::lower(Str::random(6));
            $campi[$id] = ['id' => $id, 'tipo' => $c['tipo'], 'etichetta' => $etichetta, 'obbligatorio' => (bool) ($c['obbligatorio'] ?? false),
                'opzioni' => in_array($c['tipo'], ['testo', 'area', 'numero', 'data', 'ora', 'sino', 'dichiarazione'], true) ? [] : $opzioni, 'registro' => (bool) ($c['registro'] ?? false), 'fisso' => false];
        }

        return [array_values($campi + $attuali->where('fisso', true)->all()), null];
    }

    public static function normalizza(?array $campi): array
    {
        return array_map(fn ($c) => $c + ['opzioni' => [], 'obbligatorio' => false, 'registro' => false, 'fisso' => false], $campi ?? []);
    }

    /** @return array{0: array, 1: array} regole di validazione e nomi leggibili delle risposte */
    public static function validazione(array $campi): array
    {
        $regole = ['risposte' => 'nullable|array'];
        $nomi = [];
        foreach (self::normalizza($campi) as $c) {
            $k = 'risposte.'.$c['id'];
            $vuoto = $c['obbligatorio'] ? 'required' : 'nullable';
            $regole[$k] = match ($c['tipo']) {
                'area' => [$vuoto, 'string', 'max:5000'],
                'numero' => [$vuoto, 'numeric', 'between:0,1000000'],
                'data' => [$vuoto, 'date_format:Y-m-d'],
                'ora' => [$vuoto, 'date_format:H:i'],
                'scelta' => [$vuoto, Rule::in($c['opzioni'])],
                'multipla' => [$vuoto, 'array'],
                'sino' => [$vuoto, 'in:si,no'],
                'dichiarazione' => $c['obbligatorio'] ? ['accepted'] : ['nullable', 'boolean'],
                'scala5' => [$vuoto, 'integer', 'between:1,5'],
                'scala10' => [$vuoto, 'integer', 'between:1,10'],
                default => [$vuoto, 'string', 'max:255'],
            };
            if ($c['tipo'] === 'multipla') {
                $regole["$k.*"] = [Rule::in($c['opzioni'])];
                $nomi["$k.*"] = '"'.$c['etichetta'].'"';
            }
            $nomi[$k] = '"'.Str::limit($c['etichetta'], 60).'"';
        }

        return [$regole, $nomi];
    }

    /** Tiene solo le risposte ai campi previsti, scartando quelle vuote. */
    public static function risposte(array $campi, array $inviate): array
    {
        return collect($campi)->mapWithKeys(fn ($c) => [$c['id'] => $inviate[$c['id']] ?? null])
            ->map(fn ($v) => is_array($v) ? array_values(array_unique($v)) : $v)->reject(fn ($v) => $v === null || $v === '' || $v === [])->all();
    }

    public static function leggibile(array $campo, mixed $v): string
    {
        return match (true) {
            $campo['tipo'] === 'dichiarazione' => $v ? 'Accettata' : 'Non accettata',
            $v === null || $v === '' || $v === [] => '',
            is_array($v) => implode(', ', $v),
            $campo['tipo'] === 'sino' => $v === 'si' ? 'Sì' : 'No',
            $campo['tipo'] === 'data' => Carbon::parse($v)->format('d/m/Y'),
            default => (string) $v,
        };
    }

    /** Valori possibili di una domanda a risposta chiusa: chiave salvata nei totali => testo. */
    public static function valori(array $campo): array
    {
        if (in_array($campo['tipo'], self::CON_OPZIONI, true)) {
            return $campo['opzioni'];
        }
        if (! str_starts_with($campo['tipo'], 'scala')) {
            return [];
        }
        $max = (int) substr($campo['tipo'], 5);

        return collect(range(1, $max))->mapWithKeys(fn ($n) => [$n => $n.match (true) {
            $n === 1 && isset($campo['opzioni'][0]) => ' - '.$campo['opzioni'][0],
            $n === $max && isset($campo['opzioni'][1]) => ' - '.$campo['opzioni'][1],
            default => '',
        }])->all();
    }
}
