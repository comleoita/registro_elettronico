<?php

namespace App\Services\Aule;

use App\Models\Aula;
use Illuminate\Support\Collection;

/** Metri circa da percorrere tra due aule disegnate, contando le scale. Senza disegno la distanza non si conosce. */
class Distanze
{
    /** Metri equivalenti per salire o scendere un piano, e per passare a un altro edificio. */
    private const PIANO = 20;

    private const EDIFICIO = 200;

    /** @var array<int, array{0: int, 1: int, 2: int, 3: array}> edificio, piano, livello, punto */
    private array $dove = [];

    /** @var array<int, list<array>> scale di ogni piano */
    private array $scale = [];

    /** @param Collection<int, Aula> $aule con spazio.piano.spazi caricati */
    public function __construct(Collection $aule)
    {
        foreach ($aule as $a) {
            if ($s = $a->spazio) {
                $this->dove[$a->id] = [$s->piano->edificio_id, $s->piano_id, $s->piano->livello, Geometria::etichetta($s->punti)];
                $this->scale[$s->piano_id] ??= $s->piano->spazi->where('tipo', 'scala')->map(fn ($x) => Geometria::etichetta($x->punti))->values()->all();
            }
        }
    }

    /** @param Collection<int, Aula> $aule */
    public static function tra(Collection $aule): self
    {
        $aule->loadMissing(['spazio.piano.spazi', 'spazio.piano.edificio']);

        return new self($aule);
    }

    public function piano(int $aula): ?int
    {
        return $this->dove[$aula][1] ?? null;
    }

    public function metri(int $a, int $b): ?float
    {
        if ($a === $b) {
            return 0;
        }
        if (! isset($this->dove[$a], $this->dove[$b])) {
            return null;
        }
        [$e1, $p1, $l1, $x] = $this->dove[$a];
        [$e2, $p2, $l2, $y] = $this->dove[$b];
        if ($e1 !== $e2) {
            return self::EDIFICIO + self::PIANO * (abs($l1) + abs($l2));
        }
        if ($p1 === $p2) {
            return Geometria::distanza($x, $y);
        }
        $meglio = Geometria::distanza($x, $y);
        if ($this->scale[$p1] && $this->scale[$p2]) {
            $da = min(array_map(fn ($s) => Geometria::distanza($x, $s) + Geometria::distanza($s, $y), $this->scale[$p1]));
            $a = min(array_map(fn ($s) => Geometria::distanza($x, $s) + Geometria::distanza($s, $y), $this->scale[$p2]));
            $meglio = max($da, $a);
        }

        return $meglio + self::PIANO * max(1, abs($l1 - $l2));
    }
}
