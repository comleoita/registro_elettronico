<?php

namespace App\Services\Giornalino;

use App\Models\Sito\Minisito;

/**
 * I tipi di gioco e le loro opzioni. Quello che arriva dal browser passa sempre da pulisci():
 * resta solo ciò che è previsto qui.
 */
class Gioco
{
    public const TIPI = [
        'cruciverba' => ['nome' => 'Cruciverba', 'spiega' => 'Scrivi parole e definizioni: lo schema si incrocia da solo.', 'istruzioni' => 'Scrivi le parole seguendo le definizioni.'],
        'quiz' => ['nome' => 'Quiz', 'spiega' => 'Domande con risposte, anche con foto. Oppure un test come "Che tipo di studente sei?".', 'istruzioni' => 'Scegli una risposta per ogni domanda.'],
        'nascosta' => ['nome' => 'Parola nascosta', 'spiega' => 'Una parola da indovinare in pochi tentativi.', 'istruzioni' => 'Indovina la parola. Dopo ogni tentativo vedi quali lettere sono giuste.'],
        'parole' => ['nome' => 'Trova le parole', 'spiega' => 'Le parole si nascondono in una griglia di lettere.', 'istruzioni' => 'Trova tutte le parole nella griglia.'],
        'sudoku' => ['nome' => 'Sudoku', 'spiega' => 'Classico o mini, con i numeri o con le tue lettere.', 'istruzioni' => 'Ogni riga, colonna e riquadro contiene tutti i segni, una volta sola.'],
        'coppie' => ['nome' => 'Trova le coppie', 'spiega' => 'Carte da girare o da collegare: foto, parole e definizioni.', 'istruzioni' => 'Trova le carte che vanno insieme.'],
        'differenze' => ['nome' => 'Trova le differenze', 'spiega' => 'Carichi due immagini e segni i punti diversi.', 'istruzioni' => 'Trova tutte le differenze fra le due immagini.'],
        'alveare' => ['nome' => 'Tutte con una', 'spiega' => 'Sette lettere: tutte le parole contengono quella al centro.', 'istruzioni' => 'Componi parole con queste lettere. Quella al centro ci vuole sempre; le lettere si possono ripetere.'],
        'crucinumero' => ['nome' => 'Cruciverba dei numeri', 'spiega' => 'Operazioni incrociate da completare con i numeri da 1 a 9.', 'istruzioni' => 'Metti i numeri da 1 a 9, ciascuno una volta sola. Si calcola nell\'ordine in cui si legge, da sinistra e dall\'alto.'],
    ];

    private const OPZIONI = ['cronometro' => 'b:0', 'limite' => 'n:0:3600:0', 'aiuti' => 'b:1', 'soluzione' => 'b:1', 'condividi' => 'b:1', 'finale' => 's:300', 'colore' => 'c'];

    /** Regole come in Documento: s testo, n numero intero, e scelta, b sì o no, c colore, f immagine; le altre sono elenchi. */
    private const CAMPI = [
        'cruciverba' => ['righe' => 'righe', 'schema' => 'schema', 'errori' => 'e:controlla|subito|mai'],
        'quiz' => ['genere' => 'e:giuste|profili', 'domande' => 'domande', 'profili' => 'profili', 'giudizi' => 'giudizi', 'quando' => 'e:subito|fine', 'mescola' => 'b:0', 'mescola_risposte' => 'b:0', 'secondi' => 'n:0:300:0'],
        'nascosta' => ['parola' => 'parola', 'indizio' => 's:200', 'tentativi' => 'n:3:10:6'],
        'parole' => ['righe' => 'righe', 'schema' => 'schema', 'lato' => 'n:0:20:0', 'direzioni' => 'e:normali|facili|tutte', 'elenco' => 'e:parole|definizioni|niente'],
        'sudoku' => ['schema' => 'schema', 'lato' => 'e:9|6', 'livello' => 'e:facile|medio|difficile', 'segni' => 's:9', 'errori' => 'e:controlla|subito|mai'],
        'coppie' => ['righe' => 'righe', 'modo' => 'e:memoria|collega'],
        'differenze' => ['file' => 'f', 'file2' => 'f', 'punti' => 'punti', 'errori' => 'n:0:50:0'],
        'alveare' => ['righe' => 'righe', 'centro' => 's:1', 'schema' => 'schema', 'minime' => 'n:2:6:4'],
        'crucinumero' => ['schema' => 'schema', 'livello' => 'e:facile|medio|difficile', 'operazioni' => 'e:+-|+-x|+-x:', 'errori' => 'e:controlla|subito|mai'],
    ];

    /** Con $stampa toglie i segni che i caratteri del PDF non hanno, come le faccine. */
    public static function pulisci(string $tipo, array $d, Minisito $m, bool $stampa = false): array
    {
        $file = array_flip($m->file()->immagini()->pluck('id')->all());

        return self::pulito($tipo, $d, $file, $stampa);
    }

    /** @param array<int, int> $file immagini del minisito, per numero */
    public static function pulito(string $tipo, array $d, array $file, bool $stampa = false): array
    {
        $testo = function ($v, int $max) use ($stampa): string {
            $v = is_scalar($v) ? (string) $v : '';
            $v = mb_check_encoding($v, 'UTF-8') ? preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $v) : '';

            return mb_substr(trim($stampa ? Caratteri::pulito($v) : $v), 0, $max);
        };
        $foto = fn ($v) => is_numeric($v) && isset($file[(int) $v]) ? (int) $v : null;
        $lista = fn ($v, int $max) => is_array($v) ? array_slice(array_values(array_filter($v, 'is_array')), 0, $max) : [];
        $intero = fn ($v, int $min, int $max, int $altrimenti) => is_numeric($v) ? (int) max($min, min($max, (float) $v)) : $altrimenti;
        $dati = [];
        foreach ((self::CAMPI[$tipo] ?? []) + self::OPZIONI as $campo => $regola) {
            [$come, $resto] = explode(':', $regola, 2) + [1 => ''];
            $v = $d[$campo] ?? null;
            $dati[$campo] = match ($come) {
                's' => $testo($v, (int) $resto),
                'n' => $intero($v, ...array_map('intval', explode(':', $resto))),
                'e' => in_array((string) (is_scalar($v) ? $v : ''), explode('|', $resto), true) ? (string) $v : explode('|', $resto)[0],
                'b' => $v === null ? (bool) $resto : (bool) $v,
                'c' => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : null,
                'f' => $foto($v),
                'parola' => substr(Giochi::lettere(is_string($v) ? $v : ''), 0, 12),
                'schema' => is_array($v) ? Giochi::schema($tipo, $v) : null,
                'righe' => array_map(fn ($r) => ['p' => $testo($r['p'] ?? '', 60), 'd' => $testo($r['d'] ?? '', 200)] + ($tipo === 'coppie' ? ['file' => $foto($r['file'] ?? null)] : []), $lista($v, $tipo === 'coppie' ? 18 : ($tipo === 'alveare' ? 200 : 40))),
                'profili' => array_map(fn ($r) => ['nome' => $testo($r['nome'] ?? '', 80), 'testo' => $testo($r['testo'] ?? '', 500), 'file' => $foto($r['file'] ?? null)], $lista($v, 8)),
                'giudizi' => array_map(fn ($r) => ['da' => $intero($r['da'] ?? 0, 0, 100, 0), 'testo' => $testo($r['testo'] ?? '', 300)], $lista($v, 8)),
                'punti' => array_map(fn ($r) => ['x' => round(max(0, min(100, (float) (is_numeric($r['x'] ?? null) ? $r['x'] : 50))), 1), 'y' => round(max(0, min(100, (float) (is_numeric($r['y'] ?? null) ? $r['y'] : 50))), 1), 'r' => $intero($r['r'] ?? 6, 2, 25, 6)], $lista($v, 20)),
                'domande' => array_map(fn ($r) => ['testo' => $testo($r['testo'] ?? '', 400), 'file' => $foto($r['file'] ?? null), 'spiega' => $testo($r['spiega'] ?? '', 500), 'risposte' => array_map(fn ($x) => ['t' => $testo($x['t'] ?? '', 200), 'v' => $intero($x['v'] ?? 0, 0, 7, 0)], $lista($r['risposte'] ?? null, 6))], $lista($v, 40)),
            };
        }

        return $dati;
    }

    /** Immagini citate nei dati. @return list<int> */
    public static function immagini(array $d): array
    {
        $id = [$d['file'] ?? null, $d['file2'] ?? null];
        foreach (['righe', 'domande', 'profili'] as $k) {
            array_push($id, ...array_column($d[$k] ?? [], 'file'));
        }

        return array_values(array_unique(array_filter($id)));
    }

    /**
     * Crea uno schema nuovo dalle parole e dalle opzioni.
     *
     * @return array{schema: ?array, fuori: list<string>}
     */
    public static function genera(string $tipo, array $d): array
    {
        $g = match ($tipo) {
            'cruciverba' => Giochi::cruciverba($d['righe']),
            'parole' => Giochi::parole($d['righe'], (int) ($d['lato'] ?? 0), $d['direzioni'] ?? 'normali'),
            'sudoku' => Giochi::sudoku($d['livello'] ?? 'facile', (int) ($d['lato'] ?? 9), $d['segni'] ?? ''),
            'alveare' => Giochi::alveare($d['righe'], $d['centro'] ?? '', (int) ($d['minime'] ?? 4)),
            'crucinumero' => Giochi::crucinumero($d['livello'] ?? 'facile', $d['operazioni'] ?? '+-'),
        };
        abort_if($g['schema'] === null, 422, match ($tipo) {
            'cruciverba' => 'Servono almeno due parole con una lettera in comune.',
            'alveare' => 'Servono parole fatte con al massimo sette lettere diverse, tutte con la lettera al centro.',
            'sudoku' => 'I segni devono essere tutti diversi: nove per il sudoku classico, sei per il mini.',
            'crucinumero' => 'Lo schema non è riuscito: riprova.',
            default => 'Scrivi almeno una parola di tre lettere.',
        });

        return $g;
    }

    /** Le due facce di ogni coppia; una faccia sola si ripete. @return list<array{array, array}> */
    public static function coppie(array $d): array
    {
        $facce = [];
        foreach ($d['righe'] as $r) {
            $p = $r['p'] === '' ? null : ['t' => $r['p']];
            $d2 = $r['d'] === '' ? null : ['t' => $r['d']];
            $foto = $r['file'] ? ['file' => $r['file']] : null;
            $prima = $foto ?? $p;
            if ($prima) {
                $facce[] = [$prima, ($foto ? $p : null) ?? $d2 ?? $prima];
            }
        }

        return $facce;
    }

    /** Che cosa manca per poter giocare, o null se è pronto. */
    public static function manca(string $tipo, array $d): ?string
    {
        $scritte = fn (array $r) => count(array_filter($r, fn ($x) => trim($x['p'] ?? '') !== '' || ! empty($x['file'])));
        if ($tipo === 'quiz') {
            if ($d['domande'] === []) {
                return 'Scrivi almeno una domanda.';
            }
            if ($d['genere'] === 'profili' && count(array_filter($d['profili'], fn ($p) => $p['nome'] !== '')) < 2) {
                return 'Scrivi almeno due profili.';
            }
            foreach ($d['domande'] as $n => $q) {
                $r = array_filter($q['risposte'], fn ($x) => $x['t'] !== '');
                if (($q['testo'] === '' && ! $q['file']) || count($r) < 2) {
                    return 'Completa la domanda '.($n + 1).': servono il testo e almeno due risposte.';
                }
                if ($d['genere'] === 'giuste' && ! array_filter($r, fn ($x) => $x['v'] > 0)) {
                    return 'Segna la risposta giusta della domanda '.($n + 1).'.';
                }
            }

            return null;
        }

        return match ($tipo) {
            'nascosta' => strlen($d['parola']) < 3 ? 'Scrivi la parola da indovinare, da 3 a 12 lettere.' : null,
            'coppie' => $scritte($d['righe']) < 2 ? 'Servono almeno due coppie.' : null,
            'differenze' => ! $d['file'] || ! $d['file2'] ? 'Scegli le due immagini.' : ($d['punti'] ? null : 'Segna almeno una differenza sull\'immagine.'),
            default => $d['schema'] ? null : 'Crea lo schema.',
        };
    }
}
