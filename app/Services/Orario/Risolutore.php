<?php

namespace App\Services\Orario;

/**
 * Colloca le attività nella settimana con scambi ricorsivi: si parte dalle più difficili e, quando un'attività non
 * trova posto, prende quello con meno conflitti e si prova a ricollocare chi lo occupava.
 * Il metodo è descritto pubblicamente dall'autore di FET (lalescu.ro/liviu/fet); questa è una realizzazione indipendente.
 *
 * Gli spazi sono numerati da 0: indice = giorno * oreGiorno + ora.
 * Attività: ['durata', 'docenti' => [], 'classi' => [], 'cattedre' => [], 'stanze' => [['candidate' => [], 'alunni' => n], ...], 'sede', 'orologio', 'fissa' => ?spazio, 'fissaStanze' => [], 'fondo' => ultime ore del giorno in cui metterla]
 */
class Risolutore
{
    private const PROFONDITA = 14;

    /** Tentativi ricorsivi per attività: oltre conviene spostare e proseguire. */
    private const CHIAMATE = 60;

    /** @var array<int, ?int> */
    private array $posto = [];

    private array $stanza = [];

    private array $occDocente = [];

    private array $occClasse = [];

    private array $occAula = [];

    private array $giornoCattedra = [];

    private array $spazi = [];

    private array $diario = [];

    private array $catena = [];

    private int $chiamate = 0;

    private int $limite = 0;

    private array $sfratti = [];

    private float $fine = 0;

    private int $giorni;

    private int $ore;

    /**
     * @param  array  $p  attivita, giorni, ore, classeOk[c][spazio], docenteNo[d][spazio], docenteEvita[d][spazio],
     *                    aulaNo[a][spazio], aule[a] => [posti, classi], docenti[d] => [max, consecutive, buche], maxCattedra[k], cambioSede, urti (vedi Problema::urti)
     */
    public function __construct(private array $p)
    {
        $this->giorni = $p['giorni'];
        $this->ore = $p['ore'];
    }

    /** @return array{posti: array<int, ?int>, stanze: array<int, array>, mancanti: list<int>, costo: int, buche: int} */
    public function risolvi(float $secondi, ?int $seme = null, array $partenza = []): array
    {
        mt_srand($seme ?? random_int(1, PHP_INT_MAX >> 1));
        $inizio = microtime(true);
        $this->fine = $inizio + $secondi;
        $this->prepara();
        $coda = $this->ordina();
        foreach ($partenza as $a => $s) {
            if ($s !== null && $this->posto[$a] === null && ($k = $this->conflitti($a, $s)) !== null && ! $k[0]) {
                $this->metti($a, $s, $k[1]);
            }
        }
        $coda = array_values(array_filter($coda, fn ($a) => $this->posto[$a] === null));
        $migliore = $this->foto();
        $mancanti = count($coda);
        $falliti = $sospese = [];
        $stallo = 0;
        while (($coda || $sospese) && microtime(true) < $this->fine) {
            if (! $coda) {
                // Sistemate le altre, si riprova con quelle messe da parte.
                [$coda, $sospese, $falliti] = [$sospese, [], []];
            }
            $a = array_shift($coda);
            if ($this->posto[$a] !== null) {
                continue;
            }
            $this->diario = $this->catena = [];
            $this->chiamate = 0;
            $this->limite = self::CHIAMATE;
            if (! $this->colloca($a, 0)) {
                // Un'attività che non entra non deve fermare le altre: se la ricerca ristagna, aspetta la fine.
                $falliti[$a] = ($falliti[$a] ?? 0) + 1;
                if ($stallo > 400 && $falliti[$a] > 2) {
                    $sospese[] = $a;
                    $stallo = 300;
                } else {
                    array_unshift($coda, ...$this->forza($a));
                }
            }
            $n = count(array_filter($this->posto, 'is_null'));
            $stallo++;
            if ($n < $mancanti) {
                $stallo = 0;
                $mancanti = $n;
                $migliore = $this->foto();
            }
        }
        if ($mancanti === 0) {
            $this->migliora();
            $migliore = $this->foto();
        } else {
            $this->ripristina($migliore);
        }

        return $migliore + [
            'mancanti' => array_keys(array_filter($this->posto, 'is_null')),
            'costo' => array_sum(array_map(fn ($d) => $this->costo($d), array_keys($this->occDocente))),
            'buche' => array_sum(array_map(fn ($d) => $this->buche($d), array_keys($this->occDocente))),
        ];
    }

    private function foto(): array
    {
        return ['posti' => $this->posto, 'stanze' => $this->stanza];
    }

    private function ripristina(array $foto): void
    {
        foreach (array_keys($this->posto) as $a) {
            if ($this->posto[$a] !== null) {
                $this->togli($a);
            }
        }
        foreach ($foto['posti'] as $a => $s) {
            if ($s !== null) {
                $this->metti($a, $s, $foto['stanze'][$a]);
            }
        }
    }

    private function prepara(): void
    {
        foreach ($this->p['attivita'] as $a => $x) {
            $this->posto[$a] = null;
            $this->stanza[$a] = [];
            foreach ($x['docenti'] as $d) {
                $this->occDocente[$d] ??= [];
            }
            foreach ($x['classi'] as $c) {
                $this->occClasse[$c] ??= [];
            }
        }
        foreach ($this->p['attivita'] as $a => $x) {
            if (($x['fissa'] ?? null) !== null) {
                $this->spazi[$a] = [];
                $this->metti($a, $x['fissa'], $x['fissaStanze'] ?? []);
            }
        }
        foreach ($this->p['attivita'] as $a => $x) {
            if (($x['fissa'] ?? null) === null) {
                $this->spazi[$a] = $this->possibili($x);
            }
        }
    }

    /** Spazi di partenza compatibili con le sole indisponibilità, che non cambiano durante la ricerca. */
    private function possibili(array $x): array
    {
        $ok = [];
        for ($g = 0; $g < $this->giorni; $g++) {
            for ($h = 0; $h + $x['durata'] <= $this->ore; $h++) {
                $s = $g * $this->ore + $h;
                for ($i = $s; $i < $s + $x['durata']; $i++) {
                    foreach ($x['classi'] as $c) {
                        if (empty($this->p['classeOk'][$c][$i]) || $this->fissa($this->occClasse[$c][$i] ?? null)) {
                            continue 3;
                        }
                    }
                    foreach ($x['docenti'] as $d) {
                        if (! empty($this->p['docenteNo'][$d][$i]) || $this->fissa($this->occDocente[$d][$i] ?? null)) {
                            continue 3;
                        }
                    }
                }
                $ok[] = $s;
            }
        }
        // Le ore di un solo gruppo stanno in fondo alla giornata della classe, se c'è posto.
        $fondo = isset($x['fondo']) ? array_filter($ok, fn ($s) => $s + $x['fondo'] > $this->ultima($x['classi'][0], intdiv($s, $this->ore))) : [];

        return $fondo ? array_values($fondo) : $ok;
    }

    /** Ultimo spazio della classe nel giorno, -1 se non ha lezione. */
    private function ultima(int $classe, int $giorno): int
    {
        $spazi = array_filter(range($giorno * $this->ore, ($giorno + 1) * $this->ore - 1), fn ($i) => ! empty($this->p['classeOk'][$classe][$i]));

        return $spazi ? max($spazi) : -1;
    }

    private function fissa(?int $a): bool
    {
        return $a !== null && ($this->p['attivita'][$a]['fissa'] ?? null) !== null;
    }

    /** Prima le attività con meno scelta: pochi spazi, più durata, più docenti, classi e locali coinvolti. */
    private function ordina(): array
    {
        $carico = [];
        foreach ($this->p['attivita'] as $x) {
            foreach ($x['docenti'] as $d) {
                $carico[$d] = ($carico[$d] ?? 0) + $x['durata'];
            }
        }
        $peso = [];
        foreach ($this->p['attivita'] as $a => $x) {
            if ($this->posto[$a] !== null) {
                continue;
            }
            $aule = array_map(fn ($r) => count($r['candidate']), array_filter($x['stanze'], fn ($r) => $r['candidate']));
            $peso[$a] = 1000 / (1 + count($this->spazi[$a])) + 12 * $x['durata'] + 15 * (count($x['docenti']) + count($x['classi']))
                + max(array_map(fn ($d) => $carico[$d], $x['docenti']) ?: [0]) + ($aule ? 20 / min($aule) : 0) + mt_rand(0, 100) / 50;
        }
        arsort($peso);

        return array_keys($peso);
    }

    /**
     * Chi andrebbe spostato per mettere l'attività nello spazio, e i locali da usare.
     * Null se lo spazio è impossibile (attività fisse o già mosse in questa catena).
     *
     * @return array{0: list<int>, 1: array}|null
     */
    private function conflitti(int $a, int $s): ?array
    {
        $x = $this->p['attivita'][$a];
        $via = [];
        $g = intdiv($s, $this->ore);
        $fine = $s + $x['durata'];
        for ($i = $s; $i < $fine; $i++) {
            foreach ($x['classi'] as $c) {
                if (($o = $this->occClasse[$c][$i] ?? null) !== null) {
                    $via[$o] = true;
                }
            }
            foreach ($x['docenti'] as $d) {
                if (($o = $this->occDocente[$d][$i] ?? null) !== null) {
                    $via[$o] = true;
                }
            }
        }
        foreach ($x['cattedre'] as $k) {
            $max = $this->p['maxCattedra'][$k] ?? 1;
            $presenti = array_diff_key($this->giornoCattedra[$k][$g] ?? [], $via);
            while (count($presenti) >= $max) {
                $o = array_key_first($presenti);
                $via[$o] = true;
                unset($presenti[$o]);
            }
        }
        foreach ($x['docenti'] as $d) {
            $this->limitiDocente($d, $a, $s, $x, $via);
        }
        foreach ($via as $o => $_) {
            if ($this->fissa($o) || isset($this->catena[$o])) {
                return null;
            }
        }
        $stanze = $this->locali($x, $s, $via);

        return $stanze === null ? null : [array_keys($via), $stanze];
    }

    /** Ore al giorno, ore consecutive e cambi di sede senza pausa. */
    private function limitiDocente(int $d, int $a, int $s, array $x, array &$via): void
    {
        $lim = $this->p['docenti'][$d] ?? [];
        $g = intdiv($s, $this->ore);
        $da = $g * $this->ore;
        $occ = [];
        $tot = $x['durata'];
        for ($i = $da; $i < $da + $this->ore; $i++) {
            $o = $this->occDocente[$d][$i] ?? null;
            if ($o !== null && ! isset($via[$o])) {
                $occ[$i] = $o;
                $tot++;
            }
        }
        if (! $occ) {
            return;
        }
        $togli = function (int $o) use (&$occ, &$via, &$tot) {
            $via[$o] = true;
            foreach ($occ as $i => $q) {
                if ($q === $o) {
                    unset($occ[$i]);
                    $tot--;
                }
            }
        };
        // Con orari delle ore diversi fra plessi, anche due ore di numero diverso possono cadere insieme.
        foreach (empty($this->p['urti']) ? [] : $occ as $i => $o) {
            $urti = $this->p['urti'][$x['orologio']][$this->p['attivita'][$o]['orologio']] ?? [];
            for ($k = $s; $urti && $k < $s + $x['durata']; $k++) {
                if (isset($urti[$k - $da][$i - $da])) {
                    $togli($o);
                    break;
                }
            }
        }
        if ($this->p['cambioSede'] ?? false) {
            foreach ([$s - 1, $s + $x['durata']] as $i) {
                $o = $occ[$i] ?? null;
                if ($o !== null && ($this->p['attivita'][$o]['sede'] ?? null) !== ($x['sede'] ?? null)) {
                    $togli($o);
                }
            }
        }
        $max = $lim['max'] ?? $this->ore;
        while ($tot > $max && $occ) {
            $togli($occ[array_rand($occ)]);
        }
        $cons = $lim['consecutive'] ?? $this->ore;
        while (true) {
            for ($p = $s - 1; isset($occ[$p]); $p--);
            for ($q = $s + $x['durata']; isset($occ[$q]); $q++);
            if ($q - $p - 1 <= $cons) {
                break;
            }
            if (isset($occ[$s - 1]) || isset($occ[$s + $x['durata']])) {
                $togli($occ[$p + 1] ?? $occ[$q - 1]);
            } else {
                break;
            }
        }
    }

    /** Attività di plessi con un altro orario delle ore che usano il locale nello stesso momento. Null se non si possono spostare. */
    private function accavallate(int $aula, array $x, int $s, array $via): ?array
    {
        $fuori = [];
        $da = intdiv($s, $this->ore) * $this->ore;
        foreach (empty($this->p['urti'][$x['orologio']]) ? [] : range($da, $da + $this->ore - 1) as $i) {
            foreach (array_diff_key($this->occAula[$aula][$i] ?? [], $via, $fuori) as $o => $_) {
                $urti = $this->p['urti'][$x['orologio']][$this->p['attivita'][$o]['orologio']] ?? [];
                for ($k = $s; $urti && $k < $s + $x['durata']; $k++) {
                    if (isset($urti[$k - $da][$i - $da])) {
                        if ($this->fissa($o) || isset($this->catena[$o])) {
                            return null;
                        }
                        $fuori[$o] = true;
                        break;
                    }
                }
            }
        }

        return $fuori;
    }

    /** Sceglie i locali; se sono pieni sceglie quello che costringe a spostare meno attività. */
    private function locali(array $x, int $s, array &$via): ?array
    {
        $scelti = [];
        $presi = [];
        foreach ($x['stanze'] as $n => $r) {
            if (! $r['candidate']) {
                $scelti[$n] = null;

                continue;
            }
            $meglio = null;
            foreach ($r['candidate'] as $aula) {
                [$posti, $classi] = $this->p['aule'][$aula];
                $fuori = $this->accavallate($aula, $x, $s, $via);
                if ($fuori === null) {
                    continue;
                }
                for ($i = $s; $i < $s + $x['durata']; $i++) {
                    if (! empty($this->p['aulaNo'][$aula][$i])) {
                        continue 2;
                    }
                    $dentro = array_diff_key($this->occAula[$aula][$i] ?? [], $via, $fuori);
                    $n1 = 1 + ($presi[$aula][0] ?? 0);
                    $al = $r['alunni'] + ($presi[$aula][1] ?? 0);
                    foreach ($dentro as $al1) {
                        $n1 += $al1[0];
                        $al += $al1[1];
                    }
                    foreach ($dentro as $o => $al1) {
                        if ($n1 <= $classi && ($posti === null || $al <= $posti)) {
                            break;
                        }
                        if ($this->fissa($o) || isset($this->catena[$o])) {
                            continue;
                        }
                        $fuori[$o] = true;
                        $n1 -= $al1[0];
                        $al -= $al1[1];
                    }
                    if ($n1 > $classi || ($posti !== null && $al > $posti)) {
                        continue 2;
                    }
                }
                if ($meglio === null || count($fuori) < count($meglio[1])) {
                    $meglio = [$aula, $fuori];
                    if (! $fuori) {
                        break;
                    }
                }
            }
            if ($meglio === null) {
                return null;
            }
            $scelti[$n] = $meglio[0];
            $presi[$meglio[0]] = [($presi[$meglio[0]][0] ?? 0) + 1, ($presi[$meglio[0]][1] ?? 0) + $r['alunni']];
            $via += $meglio[1];
        }

        return $scelti;
    }

    private function colloca(int $a, int $livello, int $maxLivello = self::PROFONDITA, int $maxVia = 99): bool
    {
        if (++$this->chiamate > $this->limite) {
            return false;
        }
        $scelte = [];
        foreach ($this->spazi[$a] as $s) {
            $k = $this->conflitti($a, $s);
            if ($k !== null && count($k[0]) <= $maxVia) {
                $scelte[] = [count($k[0]) * 1000 + mt_rand(0, 999), $s, $k];
            }
        }
        sort($scelte);
        foreach ($scelte as $n => [, $s, $k]) {
            if (! $k[0]) {
                $this->metti($a, $s, $k[1]);

                return true;
            }
            if ($livello >= $maxLivello || $n >= 8 || microtime(true) > $this->fine) {
                return false;
            }
            $segno = count($this->diario);
            foreach ($k[0] as $o) {
                $this->togli($o);
            }
            $this->metti($a, $s, $k[1]);
            $this->catena[$a] = true;
            $ok = true;
            foreach ($k[0] as $o) {
                if ($this->posto[$o] === null && ! $this->colloca($o, $livello + 1, $maxLivello, $maxVia)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                return true;
            }
            unset($this->catena[$a]);
            $this->annulla($segno);
        }

        return false;
    }

    /** Ultima risorsa: si mette comunque l'attività, preferendo gli spazi da cui si è sfrattato meno, e si rimette in coda chi esce. */
    private function forza(int $a): array
    {
        $this->catena = [];
        $meglio = null;
        foreach ($this->spazi[$a] as $s) {
            $k = $this->conflitti($a, $s);
            if ($k === null) {
                continue;
            }
            $voto = count($k[0]) + 3 * ($this->sfratti[$a][$s] ?? 0) + mt_rand(0, 99) / 100;
            foreach ($k[0] as $o) {
                $voto += array_sum($this->sfratti[$o] ?? []) / 10;
            }
            if ($meglio === null || $voto < $meglio[0]) {
                $meglio = [$voto, $s, $k];
            }
        }
        if ($meglio === null) {
            return [];
        }
        [, $s, $k] = $meglio;
        foreach ($k[0] as $o) {
            $this->sfratti[$o][$this->posto[$o]] = ($this->sfratti[$o][$this->posto[$o]] ?? 0) + 1;
            $this->togli($o);
        }
        $this->metti($a, $s, $k[1]);

        return $k[0];
    }

    private function metti(int $a, int $s, array $stanze): void
    {
        $x = $this->p['attivita'][$a];
        for ($i = $s; $i < $s + $x['durata']; $i++) {
            foreach ($x['docenti'] as $d) {
                $this->occDocente[$d][$i] = $a;
            }
            foreach ($x['classi'] as $c) {
                $this->occClasse[$c][$i] = $a;
            }
            foreach ($stanze as $n => $aula) {
                if ($aula !== null) {
                    $v = $this->occAula[$aula][$i][$a] ?? [0, 0];
                    $this->occAula[$aula][$i][$a] = [$v[0] + 1, $v[1] + ($x['stanze'][$n]['alunni'] ?? 0)];
                }
            }
        }
        foreach ($x['cattedre'] as $k) {
            $this->giornoCattedra[$k][intdiv($s, $this->ore)][$a] = true;
        }
        $this->posto[$a] = $s;
        $this->stanza[$a] = $stanze;
        $this->diario[] = [$a, null, []];
    }

    private function togli(int $a): void
    {
        $s = $this->posto[$a];
        $x = $this->p['attivita'][$a];
        $this->diario[] = [$a, $s, $this->stanza[$a]];
        for ($i = $s; $i < $s + $x['durata']; $i++) {
            foreach ($x['docenti'] as $d) {
                unset($this->occDocente[$d][$i]);
            }
            foreach ($x['classi'] as $c) {
                unset($this->occClasse[$c][$i]);
            }
            foreach ($this->stanza[$a] as $aula) {
                if ($aula !== null) {
                    unset($this->occAula[$aula][$i][$a]);
                }
            }
        }
        foreach ($x['cattedre'] as $k) {
            unset($this->giornoCattedra[$k][intdiv($s, $this->ore)][$a]);
        }
        $this->posto[$a] = null;
        $this->stanza[$a] = [];
    }

    private function annulla(int $segno): void
    {
        while (count($this->diario) > $segno) {
            [$a, $s, $stanze] = array_pop($this->diario);
            $s === null ? $this->togli($a) : $this->metti($a, $s, $stanze);
            array_pop($this->diario);
        }
    }

    private function buche(int $d): int
    {
        $n = 0;
        $giorni = [];
        foreach ($this->occDocente[$d] as $s => $_) {
            $giorni[intdiv($s, $this->ore)][] = $s;
        }
        foreach ($giorni as $o) {
            $n += max($o) - min($o) + 1 - count($o);
        }

        return $n;
    }

    /** Preferenze da rispettare il più possibile: poche ore buche, niente ore sgradite, giornate non spezzettate. */
    private function costo(int $d): int
    {
        $b = $this->buche($d);
        $costo = 2 * $b + 10 * max(0, $b - ($this->p['docenti'][$d]['buche'] ?? 2));
        $giorni = [];
        foreach ($this->occDocente[$d] as $s => $_) {
            $costo += empty($this->p['docenteEvita'][$d][$s]) ? 0 : 6;
            $giorni[intdiv($s, $this->ore)] = ($giorni[intdiv($s, $this->ore)] ?? 0) + 1;
        }

        return $costo + count(array_filter($giorni, fn ($n) => $n === 1));
    }

    /** Con l'orario completo, prova piccoli scambi e tiene solo quelli che non peggiorano le preferenze. */
    private function migliora(): void
    {
        $mobili = array_keys(array_filter($this->spazi));
        $fermo = 0;
        $tetto = 60 * max(1, count($mobili));
        $costi = array_map(fn ($d) => $this->costo($d), array_combine(array_keys($this->occDocente), array_keys($this->occDocente)));
        while ($mobili && array_sum($costi) > 0 && $fermo++ < $tetto && microtime(true) < $this->fine) {
            $a = $mobili[array_rand($mobili)];
            if (! array_filter($this->p['attivita'][$a]['docenti'], fn ($d) => $costi[$d] > 0) && mt_rand(0, 3)) {
                continue;
            }
            $s = $this->spazi[$a][array_rand($this->spazi[$a])];
            $prima = $this->posto[$a];
            if ($s === $prima) {
                continue;
            }
            $this->diario = $this->catena = [];
            $this->chiamate = 0;
            $this->limite = 40;
            $this->togli($a);
            $k = $this->conflitti($a, $s);
            $ok = $k !== null && count($k[0]) <= 3;
            if ($ok) {
                foreach ($k[0] as $o) {
                    $this->togli($o);
                }
                $this->metti($a, $s, $k[1]);
                $this->catena = [$a => true];
                foreach ($k[0] as $o) {
                    if ($this->posto[$o] === null && ! $this->colloca($o, 0, 4, 2)) {
                        $ok = false;
                        break;
                    }
                }
            }
            if ($ok) {
                $docenti = [];
                foreach ($this->diario as [$o]) {
                    foreach ($this->p['attivita'][$o]['docenti'] as $d) {
                        $docenti[$d] = $d;
                    }
                }
                $nuovi = array_map(fn ($d) => $this->costo($d), $docenti);
                $delta = array_sum($nuovi) - array_sum(array_intersect_key($costi, $docenti));
                if ($delta <= 0) {
                    $costi = array_replace($costi, $nuovi);
                    $fermo = $delta < 0 ? 0 : $fermo;

                    continue;
                }
            }
            $this->annulla(0);
        }
    }
}
