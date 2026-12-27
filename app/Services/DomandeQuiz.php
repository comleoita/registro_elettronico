<?php

namespace App\Services;

use App\Models\Corsi\Domanda;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Controllo delle domande dei quiz, scritte nella pagina o importate da un file JSON: le regole sono le stesse. */
class DomandeQuiz
{
    public const MASSIMO = 200;

    /** Controlla la domanda e prepara risposte e soluzione. Le opzioni hanno un codice casuale: l'ordine non dice nulla. */
    public function prepara(array $dati, ?string $tipo = null): array
    {
        $tipo ??= validator($dati, ['tipo' => ['required', Rule::in(array_keys(Domanda::TIPI))]])->validate()['tipo'];
        $dati = validator($dati, [
            'testo' => 'required|string|max:20000', 'punti' => 'required|numeric|between:0.25,100', 'spiegazione' => 'nullable|string|max:2000',
            'opzioni' => 'nullable|array|max:20', 'opzioni.*.testo' => 'nullable|string|max:500', 'opzioni.*.giusta' => 'nullable',
            'giusta' => 'nullable|in:v,f', 'accettate' => 'nullable|string|max:2000', 'valore' => 'nullable|string|max:30', 'tolleranza' => 'nullable|string|max:30',
            'coppie' => 'nullable|array|max:20', 'coppie.*.sinistra' => 'nullable|string|max:300', 'coppie.*.destra' => 'nullable|string|max:300',
        ])->validate();
        $no = fn (string $m) => throw ValidationException::withMessages(['domanda' => $m]);
        $domanda = new Domanda(['testo' => $dati['testo']]);
        if ($domanda->testo === null) {
            $no('Scrivi il testo della domanda.');
        }
        $soluzione = match ($tipo) {
            'scelta', 'multipla' => (function () use ($dati, $tipo, $no) {
                $o = collect($dati['opzioni'] ?? [])->filter(fn ($x) => filled($x['testo'] ?? null))->map(fn ($x) => ['id' => Str::lower(Str::random(8)), 'testo' => trim($x['testo']), 'giusta' => ! empty($x['giusta'])])->values();
                $giuste = $o->where('giusta', true)->pluck('id')->all();
                if ($o->count() < 2) {
                    $no('Scrivi almeno due risposte.');
                }
                if ($o->pluck('testo')->map(fn ($t) => mb_strtolower($t))->unique()->count() < $o->count()) {
                    $no('Ci sono due risposte uguali.');
                }
                if (! $giuste || ($tipo === 'scelta' && count($giuste) > 1)) {
                    $no($tipo === 'scelta' ? 'Segna una sola risposta giusta.' : 'Segna almeno una risposta giusta.');
                }

                return ['opzioni' => $o->map(fn ($x) => ['id' => $x['id'], 'testo' => $x['testo']])->all(), 'giuste' => $giuste];
            })(),
            'vf' => ['giusta' => $dati['giusta'] ?? $no('Indica se è vero o falso.')],
            'breve' => ['accettate' => array_values(array_filter(array_map(trim(...), preg_split('/\R/', $dati['accettate'] ?? '')), fn ($x) => $x !== '')) ?: $no('Scrivi almeno una risposta accettata.')],
            'numerica' => ['valore' => CorrezioneQuiz::numero($dati['valore'] ?? '') ?? $no('Scrivi il numero giusto.'), 'tolleranza' => abs(filled($dati['tolleranza'] ?? null) ? CorrezioneQuiz::numero($dati['tolleranza']) ?? $no('La tolleranza deve essere un numero.') : 0)],
            'abbina' => (function () use ($dati, $no) {
                $c = collect($dati['coppie'] ?? [])->filter(fn ($x) => filled($x['sinistra'] ?? null) && filled($x['destra'] ?? null))->values();
                if ($c->count() < 2) {
                    $no('Scrivi almeno due coppie.');
                }
                // Due voci di destra uguali valgono come una sola.
                $destra = $c->pluck('destra')->map(trim(...))->unique()->mapWithKeys(fn ($t) => [$t => Str::lower(Str::random(8))]);
                $sinistra = $c->map(fn ($x) => ['id' => Str::lower(Str::random(8)), 'testo' => trim($x['sinistra']), 'destra' => $destra[trim($x['destra'])]]);

                return ['sinistra' => $sinistra->map(fn ($x) => ['id' => $x['id'], 'testo' => $x['testo']])->all(), 'destra' => $destra->map(fn ($id, $t) => ['id' => $id, 'testo' => (string) $t])->values()->all(), 'giuste' => $sinistra->pluck('destra', 'id')->all()];
            })(),
            default => [],
        };

        return ['tipo' => $tipo, 'testo' => $domanda->testo, 'punti' => $dati['punti'], 'spiegazione' => $dati['spiegazione'] ?? null, 'dati' => $soluzione];
    }

    // --- File JSON

    /**
     * Legge le domande da un testo JSON. Se una non va bene non se ne importa nessuna, e il messaggio dice quali correggere.
     *
     * @return list<array<string, mixed>>
     */
    public function daJson(string $testo): array
    {
        $no = fn (string $m) => throw ValidationException::withMessages(['json' => $m]);
        // Gli strumenti di intelligenza artificiale spesso racchiudono il JSON fra tre apici o vi aggiungono una frase.
        $testo = trim(preg_replace('/^\xEF\xBB\xBF/', '', $testo));
        if (preg_match('/```(?:json)?\s*(.+?)```/is', $testo, $m)) {
            $testo = trim($m[1]);
        }
        $j = json_decode($testo, true);
        if (! is_array($j)) {
            $no('Il testo non è un JSON valido. Parti dal file di esempio e controlla virgole, virgolette e parentesi.');
        }
        $righe = array_is_list($j) ? $j : ($j['domande'] ?? null);
        if (! is_array($righe) || ! array_is_list($righe) || ! $righe) {
            $no('Non ci sono domande: il file deve contenere l\'elenco "domande", come nel file di esempio.');
        }
        if (count($righe) > self::MASSIMO) {
            $no('Si importano al massimo '.self::MASSIMO.' domande per volta: qui ce ne sono '.count($righe).'.');
        }
        $pronte = $errori = [];
        foreach ($righe as $i => $r) {
            try {
                $pronte[] = $this->prepara($this->dalFile($r));
            } catch (ValidationException $e) {
                $errori[] = 'Domanda '.($i + 1).': '.$e->validator->errors()->first();
            }
        }
        if ($errori) {
            $altre = count($errori) - 8;
            $no('Non ho importato nulla. '.implode(' ', array_slice($errori, 0, 8)).($altre > 0 ? " E altre $altre da correggere." : ''));
        }

        return $pronte;
    }

    /** Dalle parole del file a quelle del modulo. Il testo è semplice: eventuali segni come < restano tali. */
    private function dalFile(mixed $r): array
    {
        $no = fn (string $m) => throw ValidationException::withMessages(['domanda' => $m]);
        if (! is_array($r)) {
            $no('non è scritta come nel file di esempio.');
        }
        $tipo = is_string($r['tipo'] ?? null) ? mb_strtolower(trim($r['tipo'])) : '';
        if (! isset(Domanda::TIPI[$tipo])) {
            $no('il tipo deve essere uno fra '.implode(', ', array_keys(Domanda::TIPI)).'.');
        }
        $testo = fn (mixed $v): ?string => is_string($v) ? trim($v) : (is_int($v) || is_float($v) ? $this->numero($v) : null);
        $vero = fn (mixed $v): ?bool => is_bool($v) ? $v : (is_scalar($v) ? match (mb_strtolower(trim((string) $v))) {
            'v', 'vero', 'vera', 'true', '1', 'si', 'sì' => true, 'f', 'falso', 'falsa', 'false', '0', 'no' => false, default => null
        } : null);
        $elenco = fn (string $k) => is_array($r[$k] ?? null) ? array_values(array_filter($r[$k], fn ($x) => $x !== null)) : [];
        $domanda = $testo($r['testo'] ?? null);
        if (blank($domanda)) {
            $no('manca il testo.');
        }
        $punti = $r['punti'] ?? 1;

        return [
            'tipo' => $tipo, 'testo' => '<p>'.nl2br(e($domanda), false).'</p>', 'punti' => is_string($punti) ? str_replace(',', '.', $punti) : $punti, 'spiegazione' => $testo($r['spiegazione'] ?? null),
            'opzioni' => array_map(fn ($o) => is_array($o) ? ['testo' => $testo($o['testo'] ?? null), 'giusta' => $vero($o['giusta'] ?? false) ?? false] : ['testo' => $testo($o), 'giusta' => false], $elenco('opzioni')),
            'giusta' => $tipo === 'vf' ? match ($vero($r['risposta'] ?? null)) {
                true => 'v', false => 'f', null => null
            } : null,
            'accettate' => implode("\n", array_map(fn ($x) => preg_replace('/\s+/', ' ', (string) $testo($x)), $elenco('risposte_accettate'))),
            'valore' => $tipo === 'numerica' ? $testo($r['risposta'] ?? null) : null, 'tolleranza' => $tipo === 'numerica' ? $testo($r['tolleranza'] ?? null) : null,
            'coppie' => array_map(fn ($c) => ['sinistra' => $testo(is_array($c) ? $c['sinistra'] ?? null : null), 'destra' => $testo(is_array($c) ? $c['destra'] ?? null : null)], $elenco('coppie')),
        ];
    }

    private function numero(int|float $n): string
    {
        return is_int($n) ? (string) $n : rtrim(rtrim(number_format($n, 10, '.', ''), '0'), '.');
    }

    /** File di esempio: una domanda per ogni tipo, con le istruzioni per chi lo compila o per uno strumento di intelligenza artificiale. */
    public static function esempio(): array
    {
        return [
            'istruzioni' => [
                'Questo file mostra tutti i tipi di domanda. Sostituisci l\'elenco "domande" con le tue e importalo nel quiz o nell\'archivio.',
                'Con uno strumento di intelligenza artificiale: allega il file e chiedi, per esempio, "Prepara 10 domande sulla Rivoluzione francese per una classe terza, con questa stessa struttura. Rispondi solo con il JSON".',
                'Rileggi sempre domande e risposte prima di pubblicare il quiz. Non scrivere nomi o dati degli studenti.',
                'tipo: '.implode(', ', array_map(fn ($k, $n) => "$k ($n)", array_keys(Domanda::TIPI), Domanda::TIPI)).'.',
                'testo è obbligatorio e semplice, senza HTML. punti va da 0.25 a 100; se manca vale 1. spiegazione è facoltativa e compare con la risposta giusta.',
                'scelta: una sola opzione con "giusta": true. multipla: una o più. Da 2 a 20 opzioni, tutte diverse.',
                'vf: "risposta" è true o false. breve: "risposte_accettate" elenca le risposte valide; maiuscole e spazi in più non contano.',
                'numerica: "risposta" è un numero e "tolleranza" è lo scarto ammesso, anche 0. abbina: da 2 a 20 coppie; le voci di destra arrivano mescolate.',
                'aperta: la valuta il docente. Si importano al massimo '.self::MASSIMO.' domande per volta.',
            ],
            'domande' => [
                ['tipo' => 'scelta', 'testo' => 'Qual è la capitale d\'Italia?', 'punti' => 1, 'opzioni' => [['testo' => 'Milano', 'giusta' => false], ['testo' => 'Roma', 'giusta' => true], ['testo' => 'Napoli', 'giusta' => false], ['testo' => 'Torino', 'giusta' => false]], 'spiegazione' => 'Roma è capitale dal 1871.'],
                ['tipo' => 'multipla', 'testo' => 'Quali di questi numeri sono primi?', 'punti' => 2, 'opzioni' => [['testo' => '2', 'giusta' => true], ['testo' => '9', 'giusta' => false], ['testo' => '11', 'giusta' => true], ['testo' => '15', 'giusta' => false]], 'spiegazione' => '9 e 15 sono divisibili per 3.'],
                ['tipo' => 'vf', 'testo' => 'La Costituzione italiana è entrata in vigore il 1° gennaio 1948.', 'punti' => 1, 'risposta' => true, 'spiegazione' => 'È stata promulgata il 27 dicembre 1947.'],
                ['tipo' => 'breve', 'testo' => 'Chi ha scritto "I promessi sposi"?', 'punti' => 1, 'risposte_accettate' => ['Alessandro Manzoni', 'Manzoni'], 'spiegazione' => null],
                ['tipo' => 'numerica', 'testo' => 'Quanto vale l\'accelerazione di gravità sulla Terra, in m/s²?', 'punti' => 1.5, 'risposta' => 9.81, 'tolleranza' => 0.05, 'spiegazione' => null],
                ['tipo' => 'abbina', 'testo' => 'Abbina ogni Paese alla sua capitale.', 'punti' => 3, 'coppie' => [['sinistra' => 'Francia', 'destra' => 'Parigi'], ['sinistra' => 'Spagna', 'destra' => 'Madrid'], ['sinistra' => 'Grecia', 'destra' => 'Atene']], 'spiegazione' => null],
                ['tipo' => 'aperta', 'testo' => 'Spiega con parole tue che cos\'è la fotosintesi clorofilliana.', 'punti' => 4, 'spiegazione' => 'La risposta deve citare luce, acqua, anidride carbonica, glucosio e ossigeno.'],
            ],
        ];
    }
}
