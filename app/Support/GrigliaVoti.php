<?php

namespace App\Support;

use App\Models\Periodo;
use App\Models\Voto;
use Illuminate\Support\Collection;

/** Voti di una materia disposti in colonne numerate, per periodo e per tipo. */
class GrigliaVoti
{
    /** Colonne sempre visibili, anche se vuote. */
    private const MINIMO = 3;

    /** @var array<string, array{celle: array<int, array<int, Voto>>, numero: int, prove: array<int, Voto>}> */
    private array $tipi = [];

    /** @param Collection<int, Voto> $voti voti del solo periodo, in ordine di data; quelli di un'altra classe vanno in fondo, senza prova della classe */
    public function __construct(public readonly Periodo $periodo, private Collection $voti, private int $classe)
    {
        foreach (array_keys(config('registro.tipi_voto')) as $tipo) {
            $celle = $prove = [];
            // Prima i voti con una colonna; quelli che non ci stanno, o non ce l'hanno, nella prima libera dello studente.
            [$propri, $altrove] = $voti->where('tipo', $tipo)->partition(fn ($v) => $v->classe_id === $classe);
            foreach ($propri->sortBy(fn ($v) => [$v->colonna === null, $v->data, $v->id]) as $v) {
                for ($n = $v->colonna ?: 1; isset($celle[$v->alunno_id][$n]); $n++);
                $celle[$v->alunno_id][$n] = $v;
                $prove[$n] ??= $v;
            }
            $ultima = $prove ? max(array_keys($prove)) : 0;
            foreach ($altrove as $v) {
                for ($n = $ultima + 1; isset($celle[$v->alunno_id][$n]); $n++);
                $celle[$v->alunno_id][$n] = $v;
            }
            $ultima = $celle ? max(array_map(fn ($c) => max(array_keys($c)), $celle)) : 0;
            // C'è sempre almeno una colonna libera in fondo.
            $this->tipi[$tipo] = ['celle' => $celle, 'prove' => $prove, 'numero' => max(self::MINIMO, $ultima ? $ultima + 1 : 0)];
        }
    }

    public function daAltreClassi(): bool
    {
        return $this->voti->contains(fn ($v) => $v->classe_id !== $this->classe);
    }

    public function colonne(string $tipo): int
    {
        return $this->tipi[$tipo]['numero'];
    }

    public function totale(): int
    {
        return array_sum(array_column($this->tipi, 'numero'));
    }

    public function voto(int $alunno, string $tipo, int $colonna): ?Voto
    {
        return $this->tipi[$tipo]['celle'][$alunno][$colonna] ?? null;
    }

    /** Un voto della colonna, da cui prendere data, descrizione e peso della prova. */
    public function prova(string $tipo, int $colonna): ?Voto
    {
        return $this->tipi[$tipo]['prove'][$colonna] ?? null;
    }

    public function media(int $alunno): ?float
    {
        return Valutazione::media($this->voti->where('alunno_id', $alunno));
    }

    /** Colonna per un voto nuovo: quella della stessa prova se lo studente non ha già un voto lì, altrimenti la successiva. */
    public static function libera(Voto $v): int
    {
        $p = Periodo::per($v->data);
        $q = fn () => Voto::where(['classe_id' => $v->classe_id, 'materia_id' => $v->materia_id, 'tipo' => $v->tipo])->when($v->exists, fn ($x) => $x->whereKeyNot($v->id))
            ->when($p, fn ($x) => $x->whereBetween('data', [$p->inizio->format('Y-m-d'), $p->fine->format('Y-m-d')]));
        $stessa = $q()->where('data', $v->data->format('Y-m-d'))->where('descrizione', $v->descrizione)->whereNotNull('colonna')->value('colonna');
        if ($stessa && ! $q()->where('alunno_id', $v->alunno_id)->where('colonna', $stessa)->exists()) {
            return (int) $stessa;
        }

        return min(255, 1 + (int) $q()->max('colonna'));
    }

    /** Voti da scegliere in elenco: 10, 10-, 9½, 9+, 9 ... 1. */
    public static function scelte(array $scala): array
    {
        if (! isset($scala[1])) {
            return $scala + config('registro.codici_voto');
        }
        $voti = [];
        for ($v = 10.0; $v >= 1; $v -= .25) {
            $t = Valutazione::formatta($v);
            $voti[$t] = $t;
        }

        return $voti + config('registro.codici_voto');
    }
}
