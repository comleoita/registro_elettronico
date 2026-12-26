<?php

namespace App\Services;

use Closure;

/**
 * Calcoli dello scrutinio, senza database: assegnazione dei posti e graduatorie.
 * Regole: artt. 6, 22 e 44 dell'O.M. 215/1991.
 */
class SpoglioElezioni
{
    /** @var Closure(array): array ordine casuale, sostituibile nelle prove */
    private Closure $mescola;

    public function __construct(?Closure $mescola = null)
    {
        $this->mescola = $mescola ?? function (array $v) {
            for ($i = count($v) - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                [$v[$i], $v[$j]] = [$v[$j], $v[$i]];
            }

            return $v;
        };
    }

    /** Ordine estratto a sorte. */
    public function sorteggia(array $voci): array
    {
        return ($this->mescola)(array_values($voci));
    }

    /**
     * Posti alle liste: ogni cifra elettorale si divide per 1, 2, 3... e vincono i quozienti più alti. A parità di quoziente vale la cifra
     * maggiore, poi il sorteggio. Una lista senza altri candidati cede il posto al quoziente successivo.
     *
     * @param  array<int, array{cifra: int, candidati: int}>  $liste
     * @return array{posti: array<int, int>, passi: list<array{lista: int, cifra: int, divisore: int, sorteggio: list<int>}>}
     */
    public function dhondt(array $liste, int $seggi): array
    {
        $posti = array_map(fn () => 0, $liste);
        $passi = [];
        while (count($passi) < $seggi) {
            $migliori = [];
            foreach ($liste as $id => $l) {
                if ($l['cifra'] <= 0 || $posti[$id] >= $l['candidati']) {
                    continue;
                }
                $altra = $migliori ? $migliori[0] : null;
                // Confronto tra frazioni senza decimali: cifra/divisore.
                $confronto = $altra === null ? 1 : $l['cifra'] * ($posti[$altra] + 1) <=> $liste[$altra]['cifra'] * ($posti[$id] + 1);
                if ($confronto === 0) {
                    $confronto = $l['cifra'] <=> $liste[$altra]['cifra'];
                }
                if ($confronto > 0) {
                    $migliori = [$id];
                } elseif ($confronto === 0) {
                    $migliori[] = $id;
                }
            }
            if (! $migliori) {
                break; // candidati finiti: i posti restano scoperti
            }
            // Se i posti bastano per tutte le liste alla pari, il sorteggio decide solo l'ordine e non serve segnalarlo.
            $decisivo = count($migliori) > 1 && count($migliori) > $seggi - count($passi);
            $vince = count($migliori) > 1 ? $this->sorteggia($migliori)[0] : $migliori[0];
            $passi[] = ['lista' => $vince, 'cifra' => $liste[$vince]['cifra'], 'divisore' => ++$posti[$vince], 'sorteggio' => $decisivo ? $migliori : []];
        }

        return ['posti' => $posti, 'passi' => $passi];
    }

    /**
     * Graduatoria senza liste: più voti, poi sorteggio. Chi non ha voti non può essere eletto e resta fuori.
     *
     * @param  array<int, int>  $voti  candidato => voti
     * @return array{ordine: list<int>, sorteggi: list<array{ordine: list<int>, voti: int, decisivo: bool}>}
     */
    public function graduatoria(array $voti, int $seggi): array
    {
        $gruppi = [];
        foreach ($voti as $id => $n) {
            if ($n > 0) {
                $gruppi[$n][] = $id;
            }
        }
        krsort($gruppi);
        $ordine = $sorteggi = [];
        foreach ($gruppi as $n => $pari) {
            if (count($pari) > 1) {
                $pari = $this->sorteggia($pari);
                $sorteggi[] = ['ordine' => $pari, 'voti' => $n, 'decisivo' => count($ordine) < $seggi && count($ordine) + count($pari) > $seggi];
            }
            array_push($ordine, ...$pari);
        }

        return ['ordine' => $ordine, 'sorteggi' => $sorteggi];
    }

    /**
     * Graduatoria dentro una lista: più preferenze, poi l'ordine nella lista.
     *
     * @param  array<int, int>  $preferenze  candidato => preferenze, nell'ordine della lista
     * @return list<int>
     */
    public function inLista(array $preferenze): array
    {
        $ids = array_keys($preferenze);
        $posto = array_flip($ids);
        usort($ids, fn ($a, $b) => [$preferenze[$b], $posto[$a]] <=> [$preferenze[$a], $posto[$b]]);

        return $ids;
    }
}
