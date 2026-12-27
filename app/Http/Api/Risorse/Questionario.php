<?php

namespace App\Http\Api\Risorse;

use App\Models\Consultazione;

class Questionario extends Risorsa
{
    public static function riga(Consultazione $c, bool $daCompilare): array
    {
        return ['id' => $c->id, 'titolo' => $c->titolo, 'anonima' => (bool) $c->anonima, 'apre' => self::giorno($c->apre), 'chiude' => self::giorno($c->chiude), 'stato' => $c->stato, 'da_compilare' => $daCompilare];
    }

    public static function completa(array $d): array
    {
        $c = $d['c'];

        return ['id' => $c->id, 'titolo' => $c->titolo, 'descrizione' => $c->descrizione ? (string) $c->descrizione : null, 'anonima' => (bool) $c->anonima, 'apre' => self::giorno($c->apre), 'chiude' => self::giorno($c->chiude), 'stato' => $c->stato, 'risposto' => $d['risposto'], 'puo_rispondere' => (bool) $d['puoRispondere'],
            'domande' => $d['puoRispondere'] || $d['gestione'] ? Pratica::domande($c->domande) : [],
            'esiti' => $d['esiti'] === null ? null : self::tutte($d['esiti'], fn ($e) => ['domanda' => $e['domanda']['etichetta'], 'nascosta' => $e['nascosta'], 'risposte' => $e['nascosta'] ? 0 : $e['risposte'], 'media' => $e['media'], 'valori' => self::tutte($e['valori'], fn ($v) => ['risposta' => $v[0], 'numero' => $v[1], 'percentuale' => $v[2]]), 'testi' => array_values($e['testi'])]),
            'risposte' => $d['gestione'] ? $d['partecipazione'][0] : null, 'destinatari' => $d['gestione'] ? $d['partecipazione'][1] : null];
    }
}
