<?php

namespace App\Http\Api\Risorse;

use App\Models\FormazioneLavoro;
use App\Models\Fsl\Percorso;

/** Formazione scuola-lavoro (ex PCTO). Valutazioni e pareri restano sul sito. */
class Lavoro extends Risorsa
{
    private static function ore(int|float $minuti): float|int
    {
        return round($minuti / 60, 2);
    }

    private static function situazione(array $s): array
    {
        return ['ore' => self::ore($s['minuti']), 'ore_richieste' => $s['ore'], 'percentuale' => $s['percentuale'], 'stato' => $s['stato'], 'ore_mancanti' => self::ore($s['mancano'])];
    }

    public static function classeRiga(array $r): array
    {
        return ['classe' => self::classe($r['classe']), 'studenti' => $r['studenti'], 'completi' => $r['completi'], 'indietro' => $r['indietro'], 'media' => $r['media']];
    }

    public static function riga(array $r): array
    {
        return ['studente' => self::alunno($r['alunno']), 'situazione' => self::situazione($r)];
    }

    public static function studente(array $d): array
    {
        return ['studente' => self::alunno($d['alunno']), 'situazione' => $d['situazione'] ? self::situazione($d['situazione']) : null,
            'attivita' => self::tutte($d['alunno']->formazioneLavoro, fn ($f) => ['id' => $f->id, 'titolo' => $f->titolo, 'tipo' => $f->tipo, 'tipo_testo' => FormazioneLavoro::TIPI[$f->tipo], 'ente' => $f->ente, 'dal' => self::giorno($f->dal), 'al' => self::giorno($f->al), 'ore' => self::ore($f->minuti), 'valide' => $f->nel_triennio]),
            'percorsi' => self::tutte($d['percorsi'], self::percorso(...))];
    }

    private static function percorso(Percorso $p): array
    {
        return ['id' => $p->id, 'titolo' => $p->titolo, 'struttura' => $p->convenzione->struttura->nome, 'dal' => self::giorno($p->dal), 'al' => self::giorno($p->al), 'orario' => $p->orario, 'ore_previste' => $p->ore_previste,
            'tutor' => $p->tutor?->nominativo, 'tutor_esterno' => $p->tutor_esterno, 'patto_firmato' => (bool) $p->firmata, 'concluso' => $p->chiuso_il !== null,
            'giornate' => self::tutte($p->giornate->sortBy('data'), fn ($g) => ['id' => $g->id, 'data' => self::giorno($g->data), 'dalle' => self::ora($g->dalle), 'alle' => self::ora($g->alle), 'ore' => self::ore($g->minuti), 'attivita' => $g->attivita, 'convalidata' => $g->convalidata_il !== null])];
    }
}
