<?php

namespace App\Services\Orario;

use App\Models\Aula;
use App\Services\Aule\Distanze;

/**
 * Con le aule per materia, a orario già calcolato, sceglie quale aula usare a ogni ora: poca strada tra una lezione e l'altra e,
 * se si può, sempre la stessa aula per ogni docente. Giorni e ore non cambiano.
 */
class Stanze
{
    /** Metri da contare quando manca il disegno. */
    private const IGNOTI = 30;

    /** Quanto conta che un docente resti nella sua aula, in metri. */
    private const FEDELE = 3;

    private Distanze $distanze;

    private int $ore;

    private array $posto;

    private array $stanze;

    /** @var array<int, array<int, array<int, true>>> aula => spazio => attività */
    private array $occupata = [];

    /** @var array<string, array<int, list<array{0: int, 1: int}>>> "c3" o "d5" => spazio => [attività, membro] */
    private array $agenda = [];

    /** @var array<int, array<int, int>> docente => aula => ore */
    private array $usate = [];

    private array $metri = [];

    public function __construct(private Problema $p)
    {
        $this->distanze = Distanze::tra(Aula::whereIn('id', $p->aule->keys())->get());
        $this->ore = count($p->ore);
    }

    /** @return array{stanze: array, metri: ?int} aule scelte e metri al giorno in media per classe */
    public function riordina(array $posti, array $stanze, array $aulaNo, float $secondi = 4): array
    {
        [$this->posto, $this->stanze] = [$posti, $stanze];
        $mobili = [];
        foreach ($this->p->attivita as $a => $x) {
            if ($posti[$a] === null) {
                continue;
            }
            foreach ($x['cattedre'] as $n => $k) {
                $r = $stanze[$a][$n] ?? null;
                for ($i = $posti[$a]; $i < $posti[$a] + $x['durata']; $i++) {
                    if ($r !== null) {
                        $this->occupata[$r][$i][$a] = true;
                    }
                    $this->agenda['c'.$this->p->cattedre[$k]->classe_id][$i][] = [$a, $n];
                    $this->agenda['d'.$this->p->cattedre[$k]->docente_id][$i][] = [$a, $n];
                }
                if ($r !== null) {
                    $d = $this->p->cattedre[$k]->docente_id;
                    $this->usate[$d][$r] = ($this->usate[$d][$r] ?? 0) + $x['durata'];
                }
                if (! empty($x['stanze'][$n]['ambienti']) && $x['fissa'] === null && $r !== null) {
                    $mobili[] = [$a, $n];
                }
            }
        }
        $fine = microtime(true) + $secondi;
        $giri = 400 * count($mobili);
        mt_srand(count($mobili));
        for ($g = 0; $g < $giri && ($g % 200 || microtime(true) < $fine); $g++) {
            [$a, $n] = $mobili[mt_rand(0, count($mobili) - 1)];
            $x = $this->p->attivita[$a];
            // Solo aule della materia: chi è finito nell'aula della classe può rientrare, non il contrario.
            $scelte = $x['stanze'][$n]['ambienti'];
            $r = $scelte[mt_rand(0, count($scelte) - 1)];
            if ($r !== $this->stanze[$a][$n]) {
                $this->prova($a, $n, $r, $aulaNo, 25 * (1 - $g / $giri));
            }
        }

        return ['stanze' => $this->stanze, 'metri' => $this->media()];
    }

    private function prova(int $a, int $n, int $verso, array $aulaNo, float $caldo): void
    {
        $x = $this->p->attivita[$a];
        $da = $this->stanze[$a][$n];
        $altra = null;
        for ($i = $this->posto[$a]; $i < $this->posto[$a] + $x['durata']; $i++) {
            if (! empty($aulaNo[$verso][$i])) {
                return;
            }
            foreach ($this->occupata[$verso][$i] ?? [] as $b => $_) {
                if ($altra !== null && $altra !== $b) {
                    return;
                }
                $altra = $b;
            }
        }
        $mosse = [[$a, $n, $da, $verso]];
        if ($altra !== null) {
            $y = $this->p->attivita[$altra];
            $m = array_search($verso, $this->stanze[$altra], true);
            // Ci si scambia solo tra lezioni della stessa durata, se anche l'altra può usare questa aula.
            if ($altra === $a || $y['fissa'] !== null || $this->posto[$altra] !== $this->posto[$a] || $y['durata'] !== $x['durata'] || ! in_array($da, $y['stanze'][$m]['ambienti'] ?? [], true)) {
                return;
            }
            $mosse[] = [$altra, $m, $verso, $da];
        }
        foreach ($mosse as [$b, $m, , $r]) {
            if (($posti = $this->p->aule[$r]->posti) !== null && $this->p->attivita[$b]['stanze'][$m]['alunni'] > $posti) {
                return;
            }
        }
        // Un'aula per più classi insieme può contenere anche altri: si lascia com'è.
        if (count($this->occupata[$da][$this->posto[$a]] ?? []) > 1) {
            return;
        }
        $prima = $this->costo($mosse);
        $this->applica($mosse);
        $delta = $this->costo($mosse) - $prima;
        if ($delta > 0 && ($caldo < 0.1 || mt_rand() / mt_getrandmax() >= exp(-$delta / $caldo))) {
            $this->applica(array_map(fn ($m) => [$m[0], $m[1], $m[3], $m[2]], $mosse));
        }
    }

    private function applica(array $mosse): void
    {
        foreach ($mosse as [$a, $n, $da, $verso]) {
            $x = $this->p->attivita[$a];
            $d = $this->p->cattedre[$x['cattedre'][$n]]->docente_id;
            $this->usate[$d][$da] -= $x['durata'];
            $this->usate[$d][$verso] = ($this->usate[$d][$verso] ?? 0) + $x['durata'];
            $this->stanze[$a][$n] = $verso;
        }
        foreach ($mosse as [$a, , $da]) {
            for ($i = $this->posto[$a]; $i < $this->posto[$a] + $this->p->attivita[$a]['durata']; $i++) {
                unset($this->occupata[$da][$i][$a]);
            }
        }
        foreach ($mosse as [$a, , , $verso]) {
            for ($i = $this->posto[$a]; $i < $this->posto[$a] + $this->p->attivita[$a]['durata']; $i++) {
                $this->occupata[$verso][$i][$a] = true;
            }
        }
    }

    /** Strada prima e dopo le lezioni spostate, meno il premio per i docenti che restano nella stessa aula. */
    private function costo(array $mosse): float
    {
        $c = 0;
        $docenti = [];
        foreach ($mosse as [$a, $n]) {
            $k = $this->p->cattedre[$this->p->attivita[$a]['cattedre'][$n]];
            $docenti[$k->docente_id] = true;
            foreach (['c'.$k->classe_id => 1, 'd'.$k->docente_id => 0.5] as $chi => $peso) {
                $c += $peso * ($this->passo($chi, $this->posto[$a] - 1) + $this->passo($chi, $this->posto[$a] + $this->p->attivita[$a]['durata'] - 1));
            }
        }
        foreach ($docenti as $d => $_) {
            $c -= self::FEDELE * array_sum(array_map(fn ($n) => $n * $n, $this->usate[$d])) / 2;
        }

        return $c;
    }

    /** Metri tra la lezione di un'ora e quella dell'ora dopo, nello stesso giorno. */
    private function passo(string $chi, int $s): float
    {
        if ($s < 0 || ($s + 1) % $this->ore === 0) {
            return 0;
        }
        $meglio = null;
        foreach ($this->agenda[$chi][$s] ?? [] as [$a, $n]) {
            foreach ($this->agenda[$chi][$s + 1] ?? [] as [$b, $m]) {
                [$x, $y] = [$this->stanze[$a][$n] ?? null, $this->stanze[$b][$m] ?? null];
                if ($x !== null && $y !== null) {
                    $d = $this->metri[$x][$y] ??= $this->distanze->metri($x, $y) ?? self::IGNOTI;
                    $meglio = $meglio === null ? $d : min($meglio, $d);
                }
            }
        }

        return $meglio ?? 0;
    }

    /** Metri al giorno in media per classe; vuoto se troppe aule usate non sono disegnate per dare un numero credibile. */
    private function media(): ?int
    {
        $usate = array_filter(array_merge(...array_values(array_map(array_values(...), $this->stanze)) ?: [[]]), fn ($r) => $r !== null);
        if (! $usate || count(array_filter($usate, fn ($r) => $this->distanze->piano($r) !== null)) < 0.8 * count($usate)) {
            return null;
        }
        $tot = $giorni = 0;
        foreach ($this->agenda as $chi => $spazi) {
            if ($chi[0] === 'c') {
                $giorni += count(array_unique(array_map(fn ($s) => intdiv($s, $this->ore), array_keys($spazi))));
                $tot += array_sum(array_map(fn ($s) => $this->passo($chi, $s), array_keys($spazi)));
            }
        }

        return $giorni ? (int) round($tot / $giorni) : null;
    }
}
