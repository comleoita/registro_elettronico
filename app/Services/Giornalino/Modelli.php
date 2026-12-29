<?php

namespace App\Services\Giornalino;

use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoContenuto;
use App\Models\Sito\MinisitoGioco;
use Illuminate\Support\Collection;

/** Pagine già pronte e prima impaginazione automatica: si parte da qualcosa di finito e poi si sposta. */
class Modelli
{
    private const M = Documento::MARGINE;

    private const ALTO = 16; // sotto la testatina

    private float $l;

    private float $a;

    private float $w;

    private float $fondo;

    public function __construct(private Minisito $minisito, private string $formato = 'a4')
    {
        [$this->l, $this->a] = Documento::FORMATI[$formato];
        $this->w = $this->l - 2 * self::M;
        $this->fondo = $this->a - 16;
    }

    /** Documento senza pagine, con testatina e piè di pagina già scritti. */
    private function base(): array
    {
        return [
            'formato' => $this->formato, 'colore' => $this->minisito->colore('principale'), 'titoli' => 'lora', 'testi' => 'lora',
            'sopra' => ['sx' => '{giornale}', 'ce' => '', 'dx' => '{numero}', 'riga' => true],
            'sotto' => ['sx' => '', 'ce' => '{pagina}', 'dx' => '', 'riga' => false], 'pagine' => [],
        ];
    }

    private function pagina(array $blocchi, bool $fisse = true): array
    {
        return ['id' => 'p'.bin2hex(random_bytes(4)), 'fisse' => $fisse, 'sfondo' => null, 'blocchi' => $blocchi];
    }

    /** L'articolo del minisito copiato in un riquadro: da lì in poi il testo si cambia senza toccare quello in linea. */
    public static function daArticolo(MinisitoContenuto $c): array
    {
        return ['articolo' => $c->id, 'etichetta' => (string) ($c->rubrica['nome'] ?? ''), 'titolo' => $c->titolo, 'sommario' => (string) $c->sommario, 'firma' => (string) $c->firma, 'testo' => (string) preg_replace('#<(/?)h[1-6]\b[^>]*>#i', '<$1h3>', (string) $c->testo), 'file' => $c->copertina_id];
    }

    /** Il riquadro di un gioco del minisito, con il suo "tipo". Da lì in poi si cambia senza toccare quello in linea. */
    public static function daGioco(MinisitoGioco $g): array
    {
        $d = $g->dati;
        $proprio = in_array($g->tipo, ['cruciverba', 'parole', 'sudoku'], true);
        $istruzioni = $g->istruzioni ?: match ($g->tipo) {
            'nascosta' => 'Rimetti in ordine le lettere e scrivi la parola.',
            'coppie' => 'Unisci ogni numero alla lettera giusta.',
            'quiz' => $d['genere'] === 'profili' ? 'Segna una risposta per ogni domanda e conta quale lettera hai scelto di più.' : 'Segna la risposta giusta.',
            'differenze' => 'Trova le '.count($d['punti']).' differenze fra le due immagini.',
            'alveare' => 'Componi parole di almeno '.$d['minime'].' lettere. Quella al centro ci vuole sempre; le lettere si possono ripetere. Le parole da trovare sono '.count($d['schema']['parole']).'.',
            default => Gioco::TIPI[$g->tipo]['istruzioni'],
        };

        return ['tipo' => $proprio ? $g->tipo : 'gioco', 'titolo' => mb_substr($g->titolo, 0, 100), 'istruzioni' => $istruzioni]
            + ($proprio ? array_intersect_key($d, array_flip(['righe', 'schema', 'elenco'])) + ['colonne' => $g->tipo === 'parole' ? 4 : 2] : ['genere' => $g->tipo, 'dati' => $d, 'colonne' => 2]);
    }

    /** Un gioco da stampare da solo, con le soluzioni in fondo. */
    public function foglioGioco(MinisitoGioco $g): array
    {
        $dati = self::daGioco($g);
        $blocco = fn (array $altro = []) => Documento::blocco($dati['tipo'], self::M, self::ALTO, $this->w, $this->fondo - self::ALTO, $altro + $dati);
        $pagine = [];
        if ($g->tipo === 'quiz') {
            // Un quiz lungo prosegue nelle pagine dopo, senza spezzare le domande.
            for ($da = 1, $n = count($g->dati['domande']); $da <= $n; $da = $a + 1) {
                for ($a = $n; $a > $da && $this->altezza($blocco(['da' => $da, 'a' => $a])) > $this->a - self::ALTO; $a--);
                $pagine[] = $this->pagina([$blocco(['da' => $da, 'a' => $a] + ($da > 1 ? ['titolo' => '', 'istruzioni' => ''] : []))]);
            }
        } else {
            $pagine[] = $this->pagina([$blocco()]);
        }
        $pagine[] = $this->pagina([Documento::blocco('soluzioni', self::M, self::ALTO, $this->w, $this->fondo - self::ALTO, ['titolo' => 'Soluzioni'])]);

        return Documento::pulisci(['pagine' => $pagine, 'sopra' => ['sx' => '{giornale}', 'riga' => true]] + $this->base(), $this->minisito);
    }

    private function testata(string $titolo, string $data): array
    {
        return Documento::blocco('testata', self::M, 10, $this->w, 46, ['titolo' => $this->minisito->nome, 'sotto' => (string) ($this->minisito->testata['motto'] ?? $this->minisito->descrizione), 'sx' => $titolo, 'ce' => (string) impostazione('istituto_nome', ''), 'dx' => $data, 'logo' => $this->minisito->logo_id, 'corpo' => 66]);
    }

    /** Pagine da aggiungere nell'editor. @return array<string, array{nome: string, pagina: array}> */
    public function pronte(): array
    {
        [$m, $s, $w] = [self::M, self::ALTO, $this->w];
        $alta = $this->fondo - $s;
        $meta = ($alta - 8) / 2;
        $foto = fn ($x, $y, $w, $h) => Documento::blocco('immagine', $x, $y, $w, $h);

        return array_map(fn ($p) => ['nome' => $p[0], 'pagina' => Documento::pulisci(['formato' => $this->formato, 'pagine' => [$this->pagina($p[1], $p[2] ?? true)]], $this->minisito)['pagine'][0]], [
            'vuota' => ['Vuota', []],
            'copertina' => ['Copertina', [$this->testata('{numero}', '{data}'), Documento::blocco('articolo', $m, 62, $w, $this->fondo - 62 - 52, ['grande' => 34, 'colonne' => 3, 'alta' => 80]), Documento::blocco('sommario', $m, $this->fondo - 46, $w, 46, ['titolo' => 'In questo numero'])], false],
            'articolo' => ['Un articolo', [Documento::blocco('articolo', $m, $s, $w, $alta, ['colonne' => 3, 'grande' => 28])]],
            'due' => ['Due articoli', [Documento::blocco('articolo', $m, $s, $w, $meta, ['colonne' => 3]), Documento::blocco('forma', $m, $s + $meta + 3, $w, 2, ['forma' => 'linea', 'spesso' => .3]), Documento::blocco('articolo', $m, $s + $meta + 8, $w, $meta, ['colonne' => 3])]],
            'foto' => ['Fotografie', [$foto($m, $s, $w, $meta), $foto($m, $s + $meta + 8, ($w - 6) / 2, $meta), $foto($m + ($w + 6) / 2, $s + $meta + 8, ($w - 6) / 2, $meta)]],
            'cruciverba' => ['Cruciverba', [Documento::blocco('cruciverba', $m, $s, $w, $alta, ['titolo' => 'Cruciverba'])]],
            'giochi' => ['Parole nascoste e sudoku', [Documento::blocco('parole', $m, $s, $w, $meta + 14, ['titolo' => 'Parole nascoste', 'colonne' => 4]), Documento::blocco('sudoku', $m, $s + $meta + 22, $w, $meta - 14, ['titolo' => 'Sudoku'])]],
            'soluzioni' => ['Soluzioni dei giochi', [Documento::blocco('soluzioni', $m, $s, $w, $meta, ['titolo' => 'Soluzioni'])]],
        ]);
    }

    /**
     * Impagina gli articoli scelti: il primo in copertina, gli altri uno sotto l'altro.
     * Ognuno prende lo spazio che gli serve; se è lungo prosegue nella pagina dopo.
     *
     * @param  Collection<int, MinisitoContenuto>  $articoli
     */
    public function bozza(Collection $articoli, string $titolo, string $data): array
    {
        $doc = $this->base();
        $fogli = [[$this->testata($titolo, $data)]];
        $articoli = $articoli->values();
        if ($articoli->isNotEmpty()) {
            $conSommario = $articoli->count() > 1;
            $alto = $conSommario ? min(16 + 7 * ($articoli->count() - 1), 60) : 0;
            $limite = $this->fondo - ($conSommario ? $alto + 6 : 0);
            $primo = Documento::blocco('articolo', self::M, 62, $this->w, $limite - 62, self::daArticolo($articoli[0]) + ['grande' => 34, 'colonne' => 3, 'alta' => $this->a * .27]);
            $serve = $this->altezza($primo);
            $fogli[0][] = ['h' => min($serve, $primo['h'])] + $primo;
            if ($conSommario) {
                $fogli[0][] = Documento::blocco('sommario', self::M, $this->fondo - $alto, $this->w, $alto, ['titolo' => 'In questo numero']);
            }
            $fogli[] = [];
            $y = self::ALTO;
            if ($serve > $primo['h']) {
                $y = $this->segue($fogli, $primo, $y);
            }
            foreach ($articoli->slice(1) as $c) {
                $b = Documento::blocco('articolo', self::M, $y, $this->w, $this->a, self::daArticolo($c) + ['grande' => 24, 'colonne' => 3, 'alta' => $this->a * .2]);
                $serve = $this->altezza($b);
                $resta = $this->fondo - $y - ($y > self::ALTO ? 8 : 0);
                if ($serve > $resta && $c->copertina_id && $y > self::ALTO) {
                    // Con la foto dentro la colonna spesso ci sta.
                    $stretto = ['posto' => 'colonna'] + $b;
                    if (($s = $this->altezza($stretto)) <= $resta) {
                        [$b, $serve] = [$stretto, $s];
                    }
                }
                // Un pezzo troppo corto in fondo alla pagina non si legge: meglio cominciare nella prossima,
                // tranne quando la pagina è quasi vuota o l'articolo va comunque su due pagine.
                $pagina = $this->fondo - self::ALTO;
                $comincia = $resta >= $pagina * .7 || ($resta >= $pagina * .45 && $serve > $pagina);
                if ($y > self::ALTO && $serve > $resta && ! $comincia) {
                    $fogli[] = [];
                    $y = self::ALTO;
                    $resta = $this->fondo - $y;
                } elseif ($y > self::ALTO) {
                    $fogli[array_key_last($fogli)][] = Documento::blocco('forma', self::M, $y + 2, $this->w, 2, ['forma' => 'linea', 'spesso' => .3]);
                    $y += 8;
                }
                $b = ['y' => $y, 'h' => min($serve, $resta)] + $b;
                $fogli[array_key_last($fogli)][] = $b;
                $y += $b['h'];
                if ($serve > $resta) {
                    $fogli[] = [];
                    $y = $this->segue($fogli, $b, self::ALTO);
                }
            }
            if (end($fogli) === []) {
                array_pop($fogli);
            }
        }
        $doc['pagine'] = array_map(fn ($b, $n) => $this->pagina($b, $n > 0), array_slice($fogli, 0, Documento::PAGINE), array_keys(array_slice($fogli, 0, Documento::PAGINE)));

        return Documento::pulisci($doc, $this->minisito);
    }

    /** Continua un articolo dall'inizio dell'ultimo foglio, e se non basta in quelli dopo. */
    private function segue(array &$fogli, array $articolo, float $y): float
    {
        $catena = [$articolo];
        do {
            $s = Documento::blocco('seguito', self::M, $y, $this->w, $this->fondo - $y, ['da' => end($catena)['id'], 'colonne' => 3, 'etichetta' => 'Continua: '.$articolo['titolo']]);
            $serve = $this->altezza($s, $catena);
            $s['h'] = min($serve, $this->fondo - $y);
            $fogli[array_key_last($fogli)][] = $s;
            $catena[] = $s;
            if ($serve <= $this->fondo - $y || count($fogli) >= Documento::PAGINE) {
                return $y + $s['h'];
            }
            $fogli[] = [];
            $y = self::ALTO;
        } while (true);
    }

    /** L'altezza che serve a un riquadro per contenere tutto il suo testo; oltre il foglio se non basta una pagina. */
    private function altezza(array $b, array $prima = []): float
    {
        $doc = Documento::pulisci(['pagine' => [['blocchi' => [...$prima, ['y' => 0] + $b]]]] + $this->base(), $this->minisito);
        $entra = function (float $h) use ($b, $prima, $doc): bool {
            $doc['pagine'][0]['blocchi'][count($prima)]['h'] = $h;

            return ! (new Compositore($doc, $this->minisito))->avanza($b['id']);
        };
        [$min, $max] = [20, $this->a - self::ALTO];
        if (! $entra($max)) {
            return $max + 1;
        }
        while ($max - $min > 1.5) {
            $h = ($min + $max) / 2;
            $entra($h) ? $max = $h : $min = $h;
        }

        return ceil($max);
    }
}
