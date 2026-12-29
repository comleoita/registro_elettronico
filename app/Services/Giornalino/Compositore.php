<?php

namespace App\Services\Giornalino;

use App\Models\Sito\File;
use App\Models\Sito\Minisito;
use App\Support\Contrasto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Trasforma i riquadri in segni da disegnare. Editor, PDF e copertina usano gli stessi segni:
 * quello che si vede mentre si impagina è quello che esce dalla stampante.
 *
 * Segni, in millimetri: t testo (x, base, testo, carattere, corpo, colore, larghezza), r fondo (x, y, w, h, colore),
 * b bordo (x, y, w, h, colore, spessore), l linea (x1, y1, x2, y2, colore, spessore),
 * i immagine (numero, riquadro x y w h, disegno x y w h).
 */
class Compositore
{
    private const NERO = '#1a1a1a';

    private const GRIGIO = '#5a6772';

    private const SPAZIO = 5; // fra le colonne

    private float $larga;

    private float $alta;

    /** @var array<string, array<string, mixed>> */
    private array $riquadri;

    /** @var array<string, int> */
    private array $paginaDi = [];

    /** @var array<string, array{segni: list<array>, avanza: bool, resto: ?array}> */
    private array $fatti = [];

    /** @var Collection<int, File> */
    private Collection $file;

    /** @var list<array> */
    private array $segni = [];

    public function __construct(private array $doc, private Minisito $minisito, private array $dati = [])
    {
        [$this->larga, $this->alta] = Documento::FORMATI[$doc['formato']];
        $this->riquadri = Documento::riquadri($doc);
        foreach ($doc['pagine'] as $n => $p) {
            foreach ($p['blocchi'] as $b) {
                $this->paginaDi[$b['id']] = $n + 1;
            }
        }
        $id = collect($this->riquadri)->flatMap(fn ($b) => [$b['file'] ?? null, $b['logo'] ?? null, ...Gioco::immagini($b['dati'] ?? [])])->filter()->unique();
        $this->file = $id->isEmpty() ? collect() : $minisito->file()->immagini()->findMany($id)->keyBy('id');
    }

    /** @return Collection<int, File> */
    public function immagini(): Collection
    {
        return $this->file;
    }

    /** @return list<array{id: string, sfondo: ?string, fisse: list<array>, blocchi: list<array{id: string, x: float, y: float, segni: list<array>, avanza: bool}>}> */
    public function pagine(): array
    {
        $continuati = array_flip(array_filter(array_map(fn ($b) => $b['tipo'] === 'seguito' ? $b['da'] : null, $this->riquadri)));

        return array_map(fn ($p, $n) => [
            'id' => $p['id'], 'sfondo' => $p['sfondo'], 'fisse' => $p['fisse'] ? $this->fisse($n + 1, $p['sfondo']) : [],
            'blocchi' => array_map(fn ($b) => ['id' => $b['id'], 'x' => $b['x'], 'y' => $b['y'], 'segni' => ($f = $this->riquadro($b['id']))['segni'], 'avanza' => $f['avanza'] && ! isset($continuati[$b['id']])], $p['blocchi']),
        ], $this->doc['pagine'], array_keys($this->doc['pagine']));
    }

    public function avanza(string $id): bool
    {
        return $this->riquadro($id)['avanza'];
    }

    // --- Riquadri

    private function riquadro(string $id): array
    {
        if (isset($this->fatti[$id])) {
            return $this->fatti[$id];
        }
        $b = $this->riquadri[$id];
        // Un riquadro che prosegue sé stesso, anche per giri lunghi, si ferma qui.
        $this->fatti[$id] = ['segni' => [], 'avanza' => false, 'resto' => null];
        $prima = $b['tipo'] === 'seguito' && isset($this->riquadri[$b['da']]) ? $this->riquadro($b['da'])['resto'] : null;

        $fuori = $this->segni;
        $this->segni = [];
        [$x, $y, $w, $h] = [$b['x'], $b['y'], $b['w'], $b['h']];
        if (! in_array($b['tipo'], ['immagine', 'forma'], true)) {
            if ($b['sfondo'] ?? null) {
                $this->segni[] = ['r', $x, $y, $w, $h, $b['sfondo']];
            }
            if ($b['bordo'] ?? false) {
                $this->segni[] = ['b', $x, $y, $w, $h, $b['colore'] ?? self::NERO, .3];
            }
            if (($b['sfondo'] ?? null) || ($b['bordo'] ?? false)) {
                [$x, $y, $w, $h] = [$x + 3, $y + 3, max(2, $w - 6), max(1, $h - 6)];
            }
        }
        $resto = $this->{'fai'.ucfirst($b['tipo'])}($b, $x, $y, $w, $h, $prima);
        $fatto = ['segni' => $this->segni, 'avanza' => $resto !== null, 'resto' => is_array($resto) ? $resto : null];
        $this->segni = $fuori;

        return $this->fatti[$id] = $fatto;
    }

    /** Il testo si legge sempre: chiaro sui fondi scuri, scuro sugli altri. */
    private function inchiostro(array $b): string
    {
        return ($b['sfondo'] ?? null) && strtolower(Contrasto::testoSu($b['sfondo'])) === '#ffffff' ? '#ffffff' : self::NERO;
    }

    private function accento(array $b): string
    {
        return $b['colore'] ?? ($this->inchiostro($b) === '#ffffff' ? '#ffffff' : $this->doc['colore']);
    }

    private function titoli(string $stile = 'b'): string
    {
        return Caratteri::font($this->doc['titoli'], $stile);
    }

    private function faiTestata(array $b, float $x, float $y, float $w, float $h): ?bool
    {
        $b = $this->sostituisci($b, $this->paginaDi[$b['id']]);
        $colore = $b['colore'] ?? $this->inchiostro($b);
        $righe = ($b['sx'].$b['ce'].$b['dx']) !== '';
        $sotto = $y + $h;
        if ($righe) {
            $sotto -= 7;
            $this->segni[] = ['l', $x, $sotto, $x + $w, $sotto, $colore, .3];
            $this->segni[] = ['l', $x, $y + $h, $x + $w, $y + $h, $colore, .3];
            $this->tre($b, $x, $sotto + 4.6, $w, 9, 'titillium', $colore);
        }
        $spazio = $sotto - $y;
        $tx = $x;
        $tw = $w;
        if ($b['logo']) {
            $lato = min($spazio - 2, $w / 4);
            $this->immagine($b['logo'], $x, $y + ($spazio - $lato) / 2, $lato, $lato, 'intera');
            $tx += $lato + 4;
            $tw -= $lato + 4;
        }
        $motto = $b['sotto'] !== '' ? 12 : 0;
        $font = Caratteri::font($b['font'] ?: $this->doc['titoli'], 'b');
        // Il nome si rimpicciolisce da solo se non entra.
        $corpo = min($b['corpo'], $tw / max(.1, Caratteri::larghezza($b['titolo'] ?: ' ', $font, 1)), max(8, ($spazio - $motto * .5 - 1) / Caratteri::MM / 1.12));
        $alto = $corpo * Caratteri::MM * 1.1;
        $su = $y + max(0, ($spazio - $alto - $motto * .5) / 2);
        $this->riga($b['titolo'], $tx, $su + $alto * .78, $tw, $font, $corpo, $colore, 'centro');
        if ($motto) {
            $this->riga($b['sotto'], $tx, $su + $alto + 4.6, $tw, 'titillium', $motto, $colore, 'centro');
        }

        return null;
    }

    private function faiArticolo(array $b, float $x, float $y, float $w, float $h): array|bool|null
    {
        $fondo = $y + $h;
        $testo = $this->inchiostro($b);
        $foto = $b['file'] && $this->file->has($b['file']);
        $dida = function (float $x, float $y, float $w) use ($b, $testo): float {
            return $b['dida'] === '' ? $y : $this->blocco($b['dida'], $x, $y + .8, $w, 'titillium-i', 7.5, $testo === self::NERO ? self::GRIGIO : $testo);
        };
        $grande = function () use ($b, $x, $w, $fondo, $dida, &$y): void {
            $alta = min($b['alta'], max(5, $fondo - $y));
            $this->immagine($b['file'], $x, $y, $w, $alta, 'riempi');
            $y = $dida($x, $y + $alta, $w) + 3;
        };
        if ($foto && $b['posto'] === 'sopra') {
            $grande();
        }
        if ($b['etichetta'] !== '') {
            $y = $this->blocco($b['etichetta'], $x, $y, $w, 'titillium-b', 9, $this->accento($b)) + .6;
        }
        if ($b['titolo'] !== '') {
            $y = $this->blocco($b['titolo'], $x, $y, $w, $this->titoli(), $b['grande'], $testo, 1.14) + 1.2;
        }
        if ($b['sommario'] !== '') {
            $y = $this->blocco($b['sommario'], $x, $y, $w, 'titillium', $b['corpo'] + 1.5, $testo) + 1.2;
        }
        if ($b['firma'] !== '') {
            $y = $this->blocco('di '.$b['firma'], $x, $y, $w, 'titillium-b', max(7, $b['corpo'] - 1), $testo) + 1;
        }
        if ($foto && $b['posto'] === 'sotto') {
            $y += .8;
            $grande();
        }
        $y += 1;
        $colonne = $this->colonne($x, $y, $w, $fondo - $y, (int) $b['colonne']);
        if ($foto && $b['posto'] === 'colonna') {
            [$cx, $cy, $cw, $ch] = $colonne[0];
            $alta = min($ch, $cw / $this->proporzione($b['file']));
            if ($alta > 5) {
                $this->immagine($b['file'], $cx, $cy, $cw, $alta, 'riempi');
                $giu = $dida($cx, $cy + $alta, $cw) + 2.5;
                $colonne[0] = [$cx, $giu, $cw, $fondo - $giu];
            }
        }
        $paragrafi = self::paragrafi($b['testo']);

        return $paragrafi ? $this->colonna($paragrafi, [0, 0], $colonne, $b['corpo'], $this->doc['testi'], $b['allinea'], $testo, $this->accento($b)) : ($y > $fondo + 2 ? true : null);
    }

    private function faiSeguito(array $b, float $x, float $y, float $w, float $h, ?array $prima): ?array
    {
        $fondo = $y + $h;
        if ($b['etichetta'] !== '') {
            $y = $this->blocco($b['etichetta'], $x, $y, $w, 'titillium-b', 9, $this->accento($b)) + 1.5;
        }

        return $prima ? $this->colonna($prima['paragrafi'], $prima['da'], $this->colonne($x, $y, $w, $fondo - $y, (int) $b['colonne']), $prima['corpo'], $prima['famiglia'], $prima['allinea'], $this->inchiostro($b), $this->accento($b)) : null;
    }

    private function faiTesto(array $b, float $x, float $y, float $w, float $h): ?array
    {
        return $this->colonna(self::paragrafi($b['testo']), [0, 0], $this->colonne($x, $y, $w, $h, (int) $b['colonne']), $b['corpo'], $b['font'] ?: $this->doc['testi'], $b['allinea'], $b['colore'] ?? $this->inchiostro($b), $this->accento($b));
    }

    private function faiImmagine(array $b, float $x, float $y, float $w, float $h): ?bool
    {
        if (! $b['file'] || ! $this->file->has($b['file'])) {
            return null;
        }
        $righe = $b['dida'] === '' ? 0 : count($this->acapo($b['dida'], 'titillium-i', 8, $w));
        $alta = max(2, $h - ($righe ? $righe * 8 * Caratteri::MM * 1.3 + 1 : 0));
        $this->immagine($b['file'], $x, $y, $w, $alta, $b['adatta'], $b['fx'], $b['fy']);
        if ($b['bordo']) {
            $this->segni[] = ['b', $x, $y, $w, $alta, self::NERO, .3];
        }
        if ($righe) {
            $this->blocco($b['dida'], $x, $y + $alta + .8, $w, 'titillium-i', 8, self::GRIGIO);
        }

        return null;
    }

    private function faiForma(array $b, float $x, float $y, float $w, float $h): ?bool
    {
        if ($b['forma'] === 'linea') {
            // Più largo che alto: orizzontale. Altrimenti verticale.
            $this->segni[] = $w >= $h ? ['l', $x, $y + $h / 2, $x + $w, $y + $h / 2, $b['colore'] ?? self::NERO, max(.1, $b['spesso'])] : ['l', $x + $w / 2, $y, $x + $w / 2, $y + $h, $b['colore'] ?? self::NERO, max(.1, $b['spesso'])];

            return null;
        }
        if ($b['sfondo']) {
            $this->segni[] = ['r', $x, $y, $w, $h, $b['sfondo']];
        }
        if ($b['spesso'] > 0) {
            $this->segni[] = ['b', $x, $y, $w, $h, $b['colore'] ?? self::NERO, $b['spesso']];
        }

        return null;
    }

    private function faiSommario(array $b, float $x, float $y, float $w, float $h): ?bool
    {
        $fondo = $y + $h;
        $testo = $this->inchiostro($b);
        if ($b['titolo'] !== '') {
            $y = $this->blocco($b['titolo'], $x, $y, $w, $this->titoli(), $b['corpo'] * 1.5, $testo) + 1.5;
        }
        $corpo = $b['corpo'];
        foreach ($this->riquadri as $id => $r) {
            if ($r['tipo'] !== 'articolo' || $r['titolo'] === '') {
                continue;
            }
            $righe = $this->acapo($r['titolo'], 'titillium', $corpo, $w - 12);
            $alto = count($righe) * $corpo * Caratteri::MM * 1.3;
            if ($y + $alto + 1.5 > $fondo + .5) {
                return true;
            }
            $this->riga((string) $this->paginaDi[$id], $x, $y + $corpo * Caratteri::MM, 9, 'titillium-b', $corpo, $this->accento($b));
            $this->blocco($r['titolo'], $x + 10, $y, $w - 10, 'titillium', $corpo, $testo);
            $y += $alto + 1.2;
            $this->segni[] = ['l', $x, $y, $x + $w, $y, '#c8cdd2', .15];
            $y += 1.2;
        }

        return null;
    }

    // --- Giochi

    private function titoloGioco(array $b, float $x, float $y, float $w): float
    {
        if ($b['titolo'] !== '') {
            $y = $this->blocco($b['titolo'], $x, $y, $w, $this->titoli(), 16, $this->inchiostro($b)) + 2;
        }

        return ($b['istruzioni'] ?? '') === '' ? $y : $this->blocco($b['istruzioni'], $x, $y, $w, 'titillium', $b['corpo'], $this->inchiostro($b)) + 3;
    }

    private function faiCruciverba(array $b, float $x, float $y, float $w, float $h): array|bool|null
    {
        $fondo = $y + $h;
        $y = $this->titoloGioco($b, $x, $y, $w);
        if (! $s = $b['schema']) {
            return null;
        }
        $lato = min($w / $s['l'], ($fondo - $y) * .6 / $s['h'], 11);
        $this->schema($s, $x + ($w - $lato * $s['l']) / 2, $y, $lato, false);
        $y += $lato * $s['h'] + 4;
        $definizioni = [];
        foreach ([0 => 'Orizzontali', 1 => 'Verticali'] as $v => $nome) {
            $righe = array_values(array_filter($s['parole'], fn ($p) => $p['v'] === $v));
            if ($righe) {
                $definizioni[] = ['t' => 'h', 'n' => null, 'stretto' => false, 'p' => [[[$nome, '']]]];
                foreach ($righe as $p) {
                    $definizioni[] = ['t' => 'p', 'n' => null, 'stretto' => true, 'p' => [[[$p['n'].'.', 'b']], ...array_map(fn ($t) => [[$t, '']], preg_split('/\s+/', ($p['d'] ?: '...').' ('.strlen($p['p']).')', -1, PREG_SPLIT_NO_EMPTY))]];
                }
            }
        }

        return $this->colonna($definizioni, [0, 0], $this->colonne($x, $y, $w, $fondo - $y, (int) $b['colonne']), $b['corpo'], 'titillium', 'sinistra', $this->inchiostro($b), $this->accento($b)) ? true : null;
    }

    private function schema(array $s, float $x, float $y, float $lato, bool $risolto): void
    {
        $caselle = [];
        foreach ($s['parole'] as $p) {
            foreach (str_split($p['p']) as $i => $c) {
                $caselle[($p['x'] + ($p['v'] ? 0 : $i)).','.($p['y'] + ($p['v'] ? $i : 0))] ??= $c;
            }
        }
        foreach ($caselle as $k => $c) {
            [$cx, $cy] = array_map('intval', explode(',', $k));
            $this->segni[] = ['r', $x + $cx * $lato, $y + $cy * $lato, $lato, $lato, '#ffffff'];
            $this->segni[] = ['b', $x + $cx * $lato, $y + $cy * $lato, $lato, $lato, self::NERO, .2];
            if ($risolto) {
                $this->riga($c, $x + $cx * $lato, $y + ($cy + .74) * $lato, $lato, 'titillium-b', $lato * .68 / Caratteri::MM, self::NERO, 'centro');
            }
        }
        $scritti = [];
        foreach ($risolto ? [] : $s['parole'] as $p) {
            if (! isset($scritti[$p['n']])) {
                $scritti[$p['n']] = true;
                $this->riga((string) $p['n'], $x + ($p['x'] + .07) * $lato, $y + ($p['y'] + .32) * $lato, $lato, 'titillium', max(4, $lato * .3 / Caratteri::MM), self::NERO);
            }
        }
    }

    private function faiParole(array $b, float $x, float $y, float $w, float $h): ?bool
    {
        $fondo = $y + $h;
        $y = $this->titoloGioco($b, $x, $y, $w);
        if (! $s = $b['schema']) {
            return null;
        }
        $n = count($s['g']);
        $lato = min($w / $n, ($fondo - $y) * .72 / $n, 9);
        $this->lettere($s, $x + ($w - $lato * $n) / 2, $y, $lato, false);
        $y += $lato * $n + 4;
        if ($b['elenco'] === 'niente') {
            return null;
        }
        $spiega = array_column(array_map(fn ($r) => [Giochi::lettere($r['p']), $r['d']], $b['righe']), 1, 0);
        $voci = array_map(fn ($p) => $b['elenco'] === 'definizioni' && ($spiega[$p] ?? '') !== '' ? $spiega[$p].' ('.strlen($p).')' : $p, $s['parole']);
        $elenco = array_map(fn ($v) => ['t' => 'p', 'n' => null, 'stretto' => true, 'p' => array_map(fn ($t) => [[$t, '']], preg_split('/\s+/', $v, -1, PREG_SPLIT_NO_EMPTY))], $voci);

        return $this->colonna($elenco, [0, 0], $this->colonne($x, $y, $w, $fondo - $y, (int) $b['colonne']), $b['corpo'], 'titillium', 'sinistra', $this->inchiostro($b), $this->accento($b)) ? true : null;
    }

    private function lettere(array $s, float $x, float $y, float $lato, bool $risolto): void
    {
        $n = count($s['g']);
        $this->segni[] = ['r', $x, $y, $lato * $n, $lato * $n, '#ffffff'];
        $dentro = [];
        foreach ($s['posti'] as [$x1, $y1, $x2, $y2]) {
            $passi = max(abs($x2 - $x1), abs($y2 - $y1));
            for ($k = 0; $k <= $passi; $k++) {
                $dentro[($x1 + ($x2 <=> $x1) * $k).','.($y1 + ($y2 <=> $y1) * $k)] = true;
            }
        }
        foreach ($s['g'] as $r => $riga) {
            foreach (str_split($riga) as $c => $lettera) {
                $sua = isset($dentro["$c,$r"]);
                if ($risolto && $sua) {
                    $this->segni[] = ['r', $x + $c * $lato, $y + $r * $lato, $lato, $lato, '#d5dadf'];
                }
                $this->riga($lettera, $x + $c * $lato, $y + ($r + .7) * $lato, $lato, $risolto && $sua ? 'titillium-b' : 'titillium', $lato * .62 / Caratteri::MM, self::NERO, 'centro');
            }
        }
        $this->segni[] = ['b', $x, $y, $lato * $n, $lato * $n, self::NERO, .3];
    }

    private function faiSudoku(array $b, float $x, float $y, float $w, float $h): ?bool
    {
        $fondo = $y + $h;
        $y = $this->titoloGioco($b, $x, $y, $w);
        if ($b['schema'] && $fondo - $y > 9) {
            $tutto = min($w, $fondo - $y);
            $this->numeri($b['schema'], $x + ($w - $tutto) / 2, $y, $tutto / sqrt(strlen($b['schema']['g'])), false);
        }

        return null;
    }

    private function numeri(array $s, float $x, float $y, float $lato, bool $risolto): void
    {
        $n = strlen($s['g']) === 36 ? 6 : 9;
        $segno = mb_str_split($s['c'] ?? '123456789');
        $this->segni[] = ['r', $x, $y, $lato * $n, $lato * $n, '#ffffff'];
        for ($i = 0; $i < $n * $n; $i++) {
            $dato = $s['g'][$i] !== '.';
            if ($dato || $risolto) {
                $this->riga($segno[$s['s'][$i] - 1], $x + $i % $n * $lato, $y + (intdiv($i, $n) + .73) * $lato, $lato, $dato ? 'titillium-b' : 'titillium', $lato * .68 / Caratteri::MM, self::NERO, 'centro');
            }
        }
        for ($i = 0; $i <= $n; $i++) {
            $this->segni[] = ['l', $x + $i * $lato, $y, $x + $i * $lato, $y + $n * $lato, self::NERO, $i % 3 ? .15 : .5];
            $this->segni[] = ['l', $x, $y + $i * $lato, $x + $n * $lato, $y + $i * $lato, self::NERO, $i % ($n / 3) ? .15 : .5];
        }
    }

    private function faiGioco(array $b, float $x, float $y, float $w, float $h): ?bool
    {
        $fondo = $y + $h;
        if (Gioco::manca($b['genere'], $b['dati']) !== null) {
            $this->titoloGioco($b, $x, $y, $w);

            return null;
        }
        $y = $this->titoloGioco($b, $x, $y, $w);

        return $this->{'stampa'.ucfirst($b['genere'])}($b, $b['dati'], $x, $y, $w, $fondo - $y);
    }

    /**
     * Pezzi uno sotto l'altro, passando di colonna senza spezzarli. Vero se non ci stanno tutti.
     *
     * @param  list<\Closure(float, float, float): float>  $pezzi  disegnano a x, y, larghezza e dicono dove finiscono
     */
    private function pila(array $pezzi, array $colonne, float $stacco = 4): ?bool
    {
        $k = 0;
        $y = $colonne[0][1];
        foreach ($pezzi as $pezzo) {
            while (true) {
                [$cx, $cy, $cw, $ch] = $colonne[$k];
                $prima = count($this->segni);
                $fine = $pezzo($cx, $y, $cw);
                if ($fine <= $cy + $ch + .5) {
                    $y = $fine + $stacco;
                    break;
                }
                array_splice($this->segni, $prima);
                if (! isset($colonne[++$k])) {
                    return true;
                }
                $y = $colonne[$k][1];
            }
        }

        return null;
    }

    /** Un ordine a caso ma sempre uguale per lo stesso riquadro. @return list<int> */
    private static function mescola(string $seme, int $n): array
    {
        $ordine = range(0, $n - 1);
        usort($ordine, fn ($a, $b) => crc32("$seme-$a") <=> crc32("$seme-$b"));

        return $ordine === range(0, $n - 1) && $n > 1 ? [...array_slice($ordine, 1), 0] : $ordine;
    }

    /** Le domande del riquadro con il loro numero. @return array<int, array> */
    private static function domande(array $b): array
    {
        return array_filter($b['dati']['domande'], fn ($i) => $i + 1 >= $b['da'] && $i + 1 <= $b['a'], ARRAY_FILTER_USE_KEY);
    }

    private function stampaQuiz(array $b, array $d, float $x, float $y, float $w, float $h): ?bool
    {
        [$corpo, $colore] = [$b['corpo'], $this->inchiostro($b)];
        $pezzi = [];
        foreach (self::domande($b) as $i => $q) {
            $pezzi[] = function (float $x, float $y, float $w) use ($i, $q, $d, $corpo, $colore): float {
                $y = $this->blocco(($i + 1).'. '.$q['testo'], $x, $y, $w, 'titillium-b', $corpo, $colore) + 1;
                if ($q['file'] && $this->file->has($q['file'])) {
                    $alta = min(45, $w / $this->proporzione($q['file']));
                    $this->immagine($q['file'], $x, $y, $w, $alta, 'intera', 0, 0);
                    $y += $alta + 1.5;
                }
                $n = 0;
                foreach ($q['risposte'] as $r) {
                    if ($r['t'] !== '') {
                        // Nei test con i profili la lettera è quella del profilo: alla fine si contano.
                        $this->riga(chr(65 + ($d['genere'] === 'profili' ? $r['v'] : $n)), $x, $y + $corpo * Caratteri::MM, 5, 'titillium-b', $corpo, $colore);
                        $y = $this->blocco($r['t'], $x + 5, $y, $w - 5, 'titillium', $corpo, $colore) + .6;
                        $n++;
                    }
                }

                return $y;
            };
        }

        return $this->pila($pezzi, $this->colonne($x, $y, $w, $h, (int) $b['colonne']));
    }

    /** Sulla carta le lettere sono in disordine e si scrive la parola nelle caselle. */
    private function stampaNascosta(array $b, array $d, float $x, float $y, float $w, float $h): ?bool
    {
        $colore = $this->inchiostro($b);
        if ($d['indizio'] !== '') {
            $y = $this->blocco('Indizio: '.$d['indizio'], $x, $y, $w, 'titillium', $b['corpo'], $colore) + 3;
        }
        $n = strlen($d['parola']);
        $lato = min(14, $w / $n);
        $da = $x + ($w - $lato * $n) / 2;
        foreach (self::mescola($b['id'], $n) as $i => $k) {
            $this->riga($d['parola'][$k], $da + $i * $lato, $y + $lato * .75, $lato, 'titillium-b', $lato * .7 / Caratteri::MM, $colore, 'centro');
            $this->segni[] = ['r', $da + $i * $lato, $y + $lato * 1.2, $lato, $lato, '#ffffff'];
            $this->segni[] = ['b', $da + $i * $lato, $y + $lato * 1.2, $lato, $lato, self::NERO, .3];
        }

        return null;
    }

    private function stampaCoppie(array $b, array $d, float $x, float $y, float $w, float $h): ?bool
    {
        [$corpo, $colore] = [$b['corpo'], $this->inchiostro($b)];
        $coppie = Gioco::coppie($d);
        $ordine = self::mescola($b['id'], count($coppie));
        $larga = ($w - 24) / 2;
        $foto = (bool) array_filter($coppie, fn ($c) => isset($c[0]['file']) || isset($c[1]['file']));
        $lato = $foto ? min(22, ($h + 3) / count($coppie) - 3) : 0;
        $faccia = function (array $f, float $x, float $y, float $w) use ($corpo, $colore, $lato): float {
            if (isset($f['file'])) {
                $this->immagine($f['file'], $x, $y, $w, max(8, $lato), 'intera', 0);

                return $y + max(8, $lato);
            }

            return $this->blocco($f['t'], $x, $y, $w, 'titillium', $corpo, $colore);
        };

        return $this->pila(array_map(fn ($i) => function (float $x, float $y, float $w) use ($i, $coppie, $ordine, $larga, $faccia, $corpo, $colore): float {
            $base = $y + $corpo * Caratteri::MM;
            $this->riga(($i + 1).'.', $x, $base, 6, 'titillium-b', $corpo, $colore);
            $destra = $x + $w - $larga;
            $this->riga(chr(65 + $i).'.', $destra - 6, $base, 6, 'titillium-b', $corpo, $colore);

            return max($faccia($coppie[$i][0], $x + 6, $y, $larga - 6), $faccia($coppie[$ordine[$i]][1], $destra, $y, $larga));
        }, array_keys($coppie)), [[$x, $y, $w, $h]], 3);
    }

    private function stampaDifferenze(array $b, array $d, float $x, float $y, float $w, float $h): ?bool
    {
        // Affiancate o una sopra l'altra: come vengono più grandi.
        $p = $this->file->has($d['file']) ? $this->proporzione($d['file']) : 1;
        $accanto = min(($w - 4) / 2, $h * $p);
        $sopra = min($w, ($h - 4) / 2 * $p);
        $larga = max(5, $accanto, $sopra);
        $alta = $larga / $p;
        [$x1, $y1, $x2, $y2] = $accanto >= $sopra ? [$x + $w / 2 - 2 - $larga, $y, $x + $w / 2 + 2, $y] : [$x + ($w - $larga) / 2, $y, $x + ($w - $larga) / 2, $y + $alta + 4];
        $this->immagine($d['file'], $x1, $y1, $larga, $alta, 'riempi');
        $this->immagine($d['file2'], $x2, $y2, $larga, $alta, 'riempi');

        return null;
    }

    private function stampaAlveare(array $b, array $d, float $x, float $y, float $w, float $h): ?bool
    {
        $s = $d['schema'];
        $raggio = min(11, $w / 6, $h / 5.4);
        [$cx, $cy] = [$x + $w / 2, $y + $raggio * 2.65];
        $passo = $raggio * 1.8;
        foreach ([[0, 0, $s['c']], ...array_map(fn ($i) => [cos(deg2rad(60 * $i + 30)) * $passo, sin(deg2rad(60 * $i + 30)) * $passo, $s['l'][$i]], range(0, 5))] as $n => [$dx, $dy, $lettera]) {
            $punti = array_map(fn ($k) => [$cx + $dx + cos(deg2rad(60 * $k)) * $raggio, $cy + $dy + sin(deg2rad(60 * $k)) * $raggio], range(0, 6));
            for ($k = 0; $k < 6; $k++) {
                $this->segni[] = ['l', ...$punti[$k], ...$punti[$k + 1], $this->inchiostro($b), $n ? .3 : 1];
            }
            $this->riga($lettera, $cx + $dx - $raggio, $cy + $dy + $raggio * .33, $raggio * 2, 'titillium-b', $raggio * .95 / Caratteri::MM, $this->inchiostro($b), 'centro');
        }
        // Righe dove scrivere, finché c'è posto e servono.
        $colonne = $this->colonne($x, $cy + $raggio * 2.9 + 4, $w, $y + $h - $cy - $raggio * 2.9 - 4, 3);
        $quante = min((int) floor($colonne[0][3] / 8), (int) ceil(count($s['parole']) / count($colonne)));
        foreach ($colonne as [$rx, $ry, $rw]) {
            for ($i = 1; $i <= $quante; $i++) {
                $this->segni[] = ['l', $rx, $ry + $i * 8, $rx + $rw, $ry + $i * 8, self::GRIGIO, .2];
            }
        }

        return null;
    }

    private function stampaCrucinumero(array $b, array $d, float $x, float $y, float $w, float $h): ?bool
    {
        $lato = min(14, $w / 7, $h / 7);
        $this->conti($d['schema'], $x + ($w - $lato * 7) / 2, $y, $lato, false, $this->inchiostro($b));

        return null;
    }

    private function conti(array $s, float $x, float $y, float $lato, bool $risolto, string $colore): void
    {
        $corpo = $lato * .55 / Caratteri::MM;
        $scrivi = fn (string $t, int $c, int $r, string $tinta, string $font = 'titillium') => $this->riga(strtr($t, ['x' => "\u{D7}", '-' => "\u{2013}"]), $x + $c * $lato, $y + ($r + .69) * $lato, $lato, $font, $corpo, $tinta, 'centro');
        foreach ($s['n'] as $i => $n) {
            [$c, $r] = [$i % 3 * 2, intdiv($i, 3) * 2];
            $dato = in_array($i, $s['g'], true);
            $this->segni[] = ['r', $x + $c * $lato, $y + $r * $lato, $lato, $lato, $dato ? '#e6e9ec' : '#ffffff'];
            $this->segni[] = ['b', $x + $c * $lato, $y + $r * $lato, $lato, $lato, self::NERO, .3];
            if ($dato || $risolto) {
                $scrivi((string) $n, $c, $r, self::NERO, $dato ? 'titillium-b' : 'titillium');
            }
        }
        foreach ([0, 1, 2] as $k) {
            foreach ([0, 1] as $j) {
                $scrivi($s['o'][$k][$j], $j * 2 + 1, $k * 2, $colore);
                $scrivi($s['v'][$k][$j], $k * 2, $j * 2 + 1, $colore);
            }
            $scrivi('=', 5, $k * 2, $colore);
            $scrivi('=', $k * 2, 5, $colore);
            $scrivi((string) $s['r'][$k], 6, $k * 2, $colore, 'titillium-b');
            $scrivi((string) $s['c'][$k], $k * 2, 6, $colore, 'titillium-b');
        }
    }

    /** La soluzione di un gioco che si scrive a parole. @return list<string> */
    private function risposte(array $b): array
    {
        $d = $b['dati'];

        return match ($b['genere']) {
            'nascosta' => [$d['parola']],
            'alveare' => [implode(', ', $d['schema']['parole'])],
            'coppie' => (function () use ($b, $d) {
                $o = self::mescola($b['id'], count(Gioco::coppie($d)));

                return [implode(', ', array_map(fn ($i) => ($i + 1).'-'.chr(65 + array_search($i, $o, true)), array_keys($o)))];
            })(),
            default => $d['genere'] === 'profili'
                ? ['Quale lettera hai scelto di più?', ...array_map(fn ($p, $i) => chr(65 + $i).': '.$p['nome'].($p['testo'] === '' ? '' : '. '.$p['testo']), $d['profili'], array_keys($d['profili']))]
                : array_values(array_map(function ($q, $i) {
                    $r = array_values(array_filter($q['risposte'], fn ($x) => $x['t'] !== ''));

                    return ($i + 1).': '.implode(' o ', array_map(fn ($k) => chr(65 + $k), array_keys(array_filter($r, fn ($x) => $x['v'] > 0))));
                }, self::domande($b), array_keys(self::domande($b)))),
        };
    }

    /** Le soluzioni di tutti i giochi del numero, affiancate. */
    private function faiSoluzioni(array $b, float $x, float $y, float $w, float $h): ?bool
    {
        $fondo = $y + $h;
        $y = $this->titoloGioco($b, $x, $y, $w);
        $giochi = array_values(array_filter($this->riquadri, fn ($r) => ! empty($r['schema']) || ($r['tipo'] === 'gioco' && Gioco::manca($r['genere'], $r['dati']) === null)));
        if (! $giochi) {
            return null;
        }
        $n = count($giochi);
        // Quante per riga perché ciascuna sia più grande possibile.
        $migliore = [0, 1];
        for ($c = 1; $c <= $n; $c++) {
            $migliore = max($migliore, [min(($w - ($c - 1) * 6) / $c, ($fondo - $y) / ceil($n / $c) - 8), $c]);
        }
        [$lato, $c] = $migliore;
        if ($lato < 10) {
            return true;
        }
        $passo = ($w + 6) / $c;
        foreach ($giochi as $i => $g) {
            $gx = $x + $i % $c * $passo;
            $gy = $y + intdiv($i, $c) * ($lato + 8);
            $this->riga(($g['titolo'] ?: 'Gioco').', pagina '.$this->paginaDi[$g['id']], $gx, $gy + 3, $passo - 6, 'titillium', 8, $this->inchiostro($b));
            $s = $g['schema'] ?? $g['dati']['schema'] ?? null;
            match ($g['tipo'] === 'gioco' ? $g['genere'] : $g['tipo']) {
                'cruciverba' => $this->schema($s, $gx, $gy + 5, $lato / max($s['l'], $s['h']), true),
                'parole' => $this->lettere($s, $gx, $gy + 5, $lato / count($s['g']), true),
                'sudoku' => $this->numeri($s, $gx, $gy + 5, $lato / sqrt(strlen($s['g'])), true),
                'crucinumero' => $this->conti($s, $gx, $gy + 5, min(14, $lato / 7), true, $this->inchiostro($b)),
                'differenze' => $this->trovate($g['dati'], $gx, $gy + 5, $lato),
                default => $this->scritte($this->risposte($g), $gx, $gy + 5, $passo - 6, $lato, $b),
            };
        }

        return null;
    }

    private function trovate(array $d, float $x, float $y, float $lato): void
    {
        $p = $this->proporzione($d['file2']);
        [$w, $h] = $p > 1 ? [$lato, $lato / $p] : [$lato * $p, $lato];
        $this->immagine($d['file2'], $x, $y, $w, $h, 'riempi');
        foreach ($d['punti'] as $q) {
            $r = max(1.5, $q['r'] / 100 * $w);
            foreach ([['#ffffff', 1.1], ['#c00020', .6]] as [$colore, $spesso]) {
                $this->segni[] = ['b', $x + $q['x'] / 100 * $w - $r, $y + $q['y'] / 100 * $h - $r, $r * 2, $r * 2, $colore, $spesso];
            }
        }
    }

    /** Le risposte scritte, rimpicciolite quanto basta perché ci stiano. */
    private function scritte(array $righe, float $x, float $y, float $w, float $h, array $b): void
    {
        foreach ([$b['corpo'], 8, 7, 6, 5] as $corpo) {
            $prima = count($this->segni);
            $fine = $y;
            foreach ($righe as $r) {
                $fine = $this->blocco($r, $x, $fine, $w, 'titillium', $corpo, $this->inchiostro($b));
            }
            if ($fine <= $y + $h || $corpo === 5) {
                return;
            }
            array_splice($this->segni, $prima);
        }
    }

    // --- Testatina e piè di pagina

    /** Numero di pagina, nome del giornale e data si scrivono fra graffe: cambiano da soli. */
    private function sostituisci(array $testi, int $pagina): array
    {
        $cambia = ['{pagina}' => $pagina, '{pagine}' => count($this->doc['pagine']), '{giornale}' => Caratteri::pulito($this->minisito->nome), '{numero}' => Caratteri::pulito($this->dati['titolo'] ?? ''), '{data}' => $this->dati['data'] ?? ''];

        return array_map(fn ($t) => is_string($t) ? strtr($t, $cambia) : $t, $testi);
    }

    private function fisse(int $pagina, ?string $sfondo): array
    {
        $colore = $sfondo && strtolower(Contrasto::testoSu($sfondo)) === '#ffffff' ? '#ffffff' : self::NERO;
        $this->segni = [];
        $x = Documento::MARGINE;
        $w = $this->larga - 2 * $x;
        foreach (['sopra' => [9, 11], 'sotto' => [$this->alta - 7, $this->alta - 11.5]] as $dove => [$base, $riga]) {
            $f = $this->doc[$dove];
            if (($f['sx'].$f['ce'].$f['dx']) === '') {
                continue;
            }
            $this->tre($this->sostituisci($f, $pagina), $x, $base, $w, 8.5, 'titillium', $colore);
            if ($f['riga']) {
                $this->segni[] = ['l', $x, $riga, $x + $w, $riga, $colore, .2];
            }
        }
        [$fatti, $this->segni] = [$this->segni, []];

        return $fatti;
    }

    private function tre(array $t, float $x, float $base, float $w, float $corpo, string $font, string $colore): void
    {
        foreach (['sx' => 'sinistra', 'ce' => 'centro', 'dx' => 'destra'] as $k => $come) {
            $this->riga($t[$k], $x, $base, $w, $font, $corpo, $colore, $come);
        }
    }

    // --- Immagini

    /** Larghezza diviso altezza. */
    private function proporzione(int $id): float
    {
        $f = $this->file[$id];
        [$l, $a] = Cache::remember("lati-immagine-{$f->id}-".md5($f->percorso), now()->addDays(30), fn () => array_slice(@getimagesizefromstring((string) Storage::get($f->percorso)) ?: [4, 3], 0, 2));

        return max(.05, $l / max(1, $a));
    }

    private function immagine(int $id, float $x, float $y, float $w, float $h, string $come, float $fx = 50, float $fy = 50): void
    {
        if (! $this->file->has($id) || $w <= 0 || $h <= 0) {
            return;
        }
        $p = $this->proporzione($id);
        $perLargo = ($w / $h > $p) === ($come === 'riempi');
        [$dw, $dh] = $perLargo ? [$w, $w / $p] : [$h * $p, $h];
        $this->segni[] = ['i', $id, $x, $y, $w, $h, $x + ($w - $dw) * $fx / 100, $y + ($h - $dh) * $fy / 100, $dw, $dh];
    }

    // --- Testo

    private function riga(string $t, float $x, float $base, float $w, string $font, float $corpo, string $colore, string $allinea = 'sinistra'): void
    {
        if ($t === '') {
            return;
        }
        $l = Caratteri::larghezza($t, $font, $corpo);
        $this->segni[] = ['t', $x + match ($allinea) {
            'centro' => ($w - $l) / 2, 'destra' => $w - $l, default => 0
        }, $base, $t, $font, $corpo, $colore, $l];
    }

    /** Un testo semplice su più righe. Restituisce dove finisce. */
    private function blocco(string $t, float $x, float $y, float $w, string $font, float $corpo, string $colore, float $interlinea = 1.3): float
    {
        $alto = $corpo * Caratteri::MM * $interlinea;
        foreach ($this->acapo($t, $font, $corpo, $w) as $r) {
            $this->riga($r, $x, $y + $alto / 2 + $corpo * Caratteri::MM * .34, $w, $font, $corpo, $colore);
            $y += $alto;
        }

        return $y;
    }

    /** @return list<string> */
    private function acapo(string $t, string $font, float $corpo, float $w): array
    {
        $righe = [];
        $riga = '';
        foreach (preg_split('/\s+/u', $t, -1, PREG_SPLIT_NO_EMPTY) as $p) {
            $prova = $riga === '' ? $p : "$riga $p";
            if ($riga !== '' && Caratteri::larghezza($prova, $font, $corpo) > $w) {
                $righe[] = $riga;
                $riga = $p;
            } else {
                $riga = $prova;
            }
        }

        return $riga === '' ? $righe : [...$righe, $riga];
    }

    /** @return list<array{float, float, float, float}> */
    private function colonne(float $x, float $y, float $w, float $h, int $quante): array
    {
        $quante = max(1, min($quante, (int) max(1, floor(($w + self::SPAZIO) / (18 + self::SPAZIO)))));
        $larga = ($w - self::SPAZIO * ($quante - 1)) / $quante;

        return array_map(fn ($i) => [$x + $i * ($larga + self::SPAZIO), $y, $larga, max(0, $h)], range(0, $quante - 1));
    }

    /** Mette il testo nelle colonne e le pareggia. Restituisce quello che non entra, da continuare altrove. */
    private function colonna(array $paragrafi, array $da, array $colonne, float $corpo, string $famiglia, string $allinea, string $colore, string $accento): ?array
    {
        $prova = fn (array $c) => $this->scorri($paragrafi, $da, $c, $corpo, $famiglia, $allinea, $colore, $accento);
        [$segni, $resto] = $prova($colonne);
        if (! $resto && count($colonne) > 1) {
            // La stessa altezza più bassa che contiene tutto: le colonne finiscono alla pari.
            [$min, $max] = [0, max(array_column($colonne, 3))];
            $fondo = max(array_map(fn ($c) => $c[1] + $c[3], $colonne));
            for ($i = 0; $i < 9; $i++) {
                $meno = ($min + $max) / 2;
                $tagliate = array_map(fn ($c) => [$c[0], $c[1], $c[2], max(0, $c[3] - $meno)], $colonne);
                [$s, $r] = $prova($tagliate);
                if ($r || $fondo - $meno < 0) {
                    $max = $meno;
                } else {
                    [$min, $segni] = [$meno, $s];
                }
            }
        }
        array_push($this->segni, ...$segni);

        return $resto ? $resto + ['corpo' => $corpo, 'famiglia' => $famiglia, 'allinea' => $allinea] : null;
    }

    /** @return array{list<array>, ?array{paragrafi: array, da: array{int, int}}} */
    private function scorri(array $par, array $da, array $colonne, float $corpo, string $famiglia, string $allinea, string $colore, string $accento): array
    {
        [$ip, $iw] = $da;
        $segni = [];
        $base = $corpo * Caratteri::MM * 1.34;
        foreach ($colonne as [$cx, $cy, $cw, $ch]) {
            $y = 0;
            while ($ip < count($par)) {
                ['t' => $tipo, 'p' => $parole] = $par[$ip];
                $titolo = $tipo === 'h';
                $punti = $titolo ? $corpo * 1.18 : $corpo;
                $alto = $titolo ? $base * 1.18 : $base;
                $sopra = $y > 0 && $iw === 0 && ! $par[$ip]['stretto'] ? $base * ($titolo ? .7 : .4) : 0;
                // Un titoletto non resta da solo in fondo alla colonna.
                if ($y + $sopra + $alto + ($titolo && isset($par[$ip + 1]) ? $base * 1.5 : 0) > $ch + .01) {
                    continue 2;
                }
                $y += $sopra;
                $rientro = $tipo === 'q' ? 4 : ($tipo === 'li' ? 4.5 : 0);
                $fam = $titolo ? $this->doc['titoli'] : $famiglia;
                $fisso = $titolo ? 'b' : ($tipo === 'q' ? 'i' : '');
                [$fine, $parole] = $this->quante($parole, $iw, $cw - $rientro, $fam, $fisso, $punti);
                $par[$ip]['p'] = $parole;
                $riga = $cy + $y + $alto / 2 + $punti * Caratteri::MM * .34;
                if ($tipo === 'q') {
                    $segni[] = ['l', $cx + 1, $cy + $y, $cx + 1, $cy + $y + $alto, $accento, .6];
                } elseif ($tipo === 'li' && $iw === 0) {
                    $segno = $par[$ip]['n'] === null ? "\u{2022}" : $par[$ip]['n'].'.';
                    $segni[] = ['t', $cx + ($par[$ip]['n'] === null ? 1 : 0), $riga, $segno, $fam, $punti, $colore, Caratteri::larghezza($segno, $fam, $punti)];
                }
                $come = $titolo && $allinea === 'giustificato' ? 'sinistra' : $allinea;
                array_push($segni, ...$this->stendi(array_slice($parole, $iw, $fine - $iw), $cx + $rientro, $riga, $cw - $rientro, $fam, $fisso, $punti, $colore, $come, $fine >= count($parole)));
                $y += $alto;
                [$ip, $iw] = $fine >= count($parole) ? [$ip + 1, 0] : [$ip, $fine];
            }
            break;
        }

        return [$segni, $ip < count($par) ? ['paragrafi' => $par, 'da' => [$ip, $iw]] : null];
    }

    private static function stile(string $suo, string $fisso): string
    {
        $s = $suo.$fisso;

        return (str_contains($s, 'b') ? 'b' : '').(str_contains($s, 'i') ? 'i' : '');
    }

    private function largaParola(array $parola, string $fam, string $fisso, float $corpo): float
    {
        return array_sum(array_map(fn ($p) => Caratteri::larghezza($p[0], Caratteri::font($fam, self::stile($p[1], $fisso)), $corpo), $parola));
    }

    /** Fino a quale parola arriva la riga. Una parola più larga della colonna si spezza. @return array{int, array} */
    private function quante(array $parole, int $da, float $w, string $fam, string $fisso, float $corpo): array
    {
        $spazio = Caratteri::larghezza(' ', Caratteri::font($fam, $fisso), $corpo);
        $l = 0;
        for ($i = $da; $i < count($parole); $i++) {
            $sua = $this->largaParola($parole[$i], $fam, $fisso, $corpo);
            if ($i === $da && $sua > $w) {
                [$prima, $dopo] = [[], []];
                foreach ($parole[$i] as [$t, $s]) {
                    foreach (mb_str_split($t) as $c) {
                        $l += Caratteri::larghezza($c, Caratteri::font($fam, self::stile($s, $fisso)), $corpo);
                        if ($l <= $w || ! $prima) {
                            $prima[] = [$c, $s];
                        } else {
                            $dopo[] = [$c, $s];
                        }
                    }
                }
                array_splice($parole, $i, 1, array_values(array_filter([self::unisci($prima), self::unisci($dopo)])));

                return [$i + 1, $parole];
            }
            $l += $sua + ($i > $da ? $spazio : 0);
            if ($l > $w + .01) {
                return [$i, $parole];
            }
        }

        return [$i, $parole];
    }

    private static function unisci(array $pezzi): array
    {
        $uniti = [];
        foreach ($pezzi as [$t, $s]) {
            if ($uniti && end($uniti)[1] === $s) {
                $uniti[array_key_last($uniti)][0] .= $t;
            } else {
                $uniti[] = [$t, $s];
            }
        }

        return $uniti;
    }

    private function stendi(array $parole, float $x, float $base, float $w, string $fam, string $fisso, float $corpo, string $colore, string $allinea, bool $ultima): array
    {
        $segni = [];
        $spazio = Caratteri::larghezza(' ', Caratteri::font($fam, $fisso), $corpo);
        $metti = function (string $t, string $stile) use (&$segni, &$x, $base, $fam, $fisso, $corpo, $colore): void {
            $font = Caratteri::font($fam, self::stile($stile, $fisso));
            $l = Caratteri::larghezza($t, $font, $corpo);
            $segni[] = ['t', $x, $base, $t, $font, $corpo, $colore, $l];
            $x += $l;
        };
        $larghe = array_map(fn ($p) => $this->largaParola($p, $fam, $fisso, $corpo), $parole);
        if ($allinea === 'giustificato' && ! $ultima && count($parole) > 1) {
            $vuoto = ($w - array_sum($larghe)) / (count($parole) - 1);
            // Con poche parole gli spazi diventerebbero voragini.
            if ($vuoto < $spazio * 4) {
                foreach ($parole as $i => $p) {
                    $x += $i ? $vuoto : 0;
                    foreach ($p as [$t, $s]) {
                        $metti($t, $s);
                    }
                }

                return $segni;
            }
        }
        $pezzi = [];
        foreach ($parole as $i => $p) {
            foreach ($p as $k => [$t, $s]) {
                $pezzi[] = [($i && ! $k ? ' ' : '').$t, $s];
            }
        }
        $pezzi = self::unisci($pezzi);
        $x += match ($allinea) {
            'centro' => ($w - $this->largaParola($pezzi, $fam, $fisso, $corpo)) / 2, 'destra' => $w - $this->largaParola($pezzi, $fam, $fisso, $corpo), default => 0
        };
        foreach ($pezzi as [$t, $s]) {
            $metti($t, $s);
        }

        return $segni;
    }

    /**
     * Dal testo formattato ai paragrafi: t tipo (p, h titoletto, q citazione, li elenco), n numero della voce,
     * stretto se è attaccato al precedente, p parole, ciascuna fatta di pezzi [testo, stile].
     *
     * @return list<array{t: string, n: ?int, stretto: bool, p: list<list<array{string, string}>>}>
     */
    public static function paragrafi(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }
        $dom = new \DOMDocument;
        $prima = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prima);
        $fatti = [];
        $qui = ['t' => 'p', 'n' => null, 'stretto' => false, 'p' => []];
        $aperta = false; // la parola non è finita: il pezzo che segue le resta attaccato
        $chiudi = function (string $tipo = 'p', ?int $n = null, bool $stretto = false) use (&$fatti, &$qui, &$aperta): void {
            if ($qui['p']) {
                $fatti[] = $qui;
            }
            $qui = ['t' => $tipo, 'n' => $n, 'stretto' => $stretto, 'p' => []];
            $aperta = false;
        };
        $visita = function (\DOMNode $nodo, string $stile, string $tipo) use (&$visita, &$qui, &$aperta, $chiudi): void {
            foreach ($nodo->childNodes as $f) {
                if ($f instanceof \DOMText) {
                    foreach (preg_split('/(\s+)/u', Caratteri::pulito($f->data), -1, PREG_SPLIT_DELIM_CAPTURE) as $t) {
                        if (trim($t) === '') {
                            $aperta = $aperta && $t === '';
                        } elseif ($aperta) {
                            $qui['p'][array_key_last($qui['p'])][] = [$t, $stile];
                        } else {
                            $qui['p'][] = [[$t, $stile]];
                            $aperta = true;
                        }
                    }
                } elseif ($f instanceof \DOMElement) {
                    $nome = strtolower($f->tagName);
                    if ($nome === 'br') {
                        $chiudi($tipo === 'li' ? 'p' : $tipo, null, true);
                    } elseif (in_array($nome, ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'li', 'tr', 'figure', 'figcaption', 'ul', 'ol', 'table'], true)) {
                        $suo = match (true) {
                            $nome[0] === 'h' => 'h', $nome === 'blockquote' => 'q', $nome === 'li' => 'li', default => $tipo
                        };
                        $n = null;
                        if ($nome === 'li' && $f->parentNode instanceof \DOMElement && $f->parentNode->tagName === 'ol') {
                            $n = 1;
                            for ($s = $f->previousSibling; $s; $s = $s->previousSibling) {
                                $n += $s instanceof \DOMElement && $s->tagName === 'li' ? 1 : 0;
                            }
                        }
                        // Il paragrafo dentro una voce di elenco resta la voce, con il suo numero.
                        if (! ($nome === 'p' && $tipo === 'li' && ! $qui['p'])) {
                            $chiudi($suo, $n, $nome === 'li');
                        }
                        $visita($f, $stile, $suo);
                        $chiudi($tipo);
                    } else {
                        $aggiunge = in_array($nome, ['strong', 'b'], true) ? 'b' : (in_array($nome, ['em', 'i'], true) ? 'i' : '');
                        $visita($f, self::stile($stile, $aggiunge), $tipo);
                        if ($nome === 'td' || $nome === 'th') {
                            $aperta = false;
                        }
                    }
                }
            }
        };
        $visita($dom->getElementsByTagName('body')->item(0) ?? $dom, '', 'p');
        $chiudi();

        return $fatti;
    }
}
