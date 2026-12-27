<?php

namespace App\Http\Api\Risorse;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Docente;

/** Anagrafica. Codici fiscali, matricole, note riservate e fascicoli restano nelle pagine. */
class Scheda extends Risorsa
{
    public static function rigaAlunno(Alunno $a): array
    {
        return ['id' => $a->id, 'nominativo' => $a->nominativo, 'classe' => self::classe($a->classe), 'gruppo' => $a->gruppo?->nome, 'data_nascita' => self::giorno($a->data_nascita)];
    }

    public static function schedaAlunno(Alunno $a, bool $gestione): array
    {
        return self::rigaAlunno($a) + ['luogo_nascita' => $a->luogo_nascita ? $a->luogo_nascita.($a->provincia_nascita ? " ({$a->provincia_nascita})" : '') : null, 'religione' => etichetta('religione', $a->religione), 'uscita_autonoma' => (bool) $a->uscita_autonoma, 'bes' => $a->bes ? etichetta('bes', $a->bes) : null,
            'genitori' => self::tutte($a->genitori, fn ($g) => ['nominativo' => $g->nominativo, 'parentela' => etichetta('parentele', $g->pivot->parentela), 'email' => $g->email, 'telefono' => $g->telefono]),
            'recapiti' => $gestione ? ['indirizzo' => trim(implode(' ', array_filter([$a->indirizzo, $a->cap, $a->comune, $a->provincia]))) ?: null, 'email' => $a->email, 'telefono' => $a->telefono] : null];
    }

    public static function rigaDocente(Docente $d): array
    {
        return ['id' => $d->id, 'nominativo' => $d->nominativo, 'classe_concorso' => $d->classeConcorso?->codice, 'in_servizio' => $d->inServizio()];
    }

    public static function docente(Docente $d): array
    {
        return self::rigaDocente($d) + ['tempo_determinato' => (bool) $d->tempo_determinato, 'email' => $d->email, 'telefono' => $d->telefono, 'ore_settimanali' => (int) $d->cattedre->sum('ore_settimanali'),
            'cattedre' => self::tutte($d->cattedre, fn ($c) => ['classe' => self::classe($c->classe), 'materia' => self::materia($c->materia), 'ore' => (int) $c->ore_settimanali, 'supplente' => $c->sostituzioni->first()?->supplente->nominativo])];
    }

    public static function rigaClasse(Classe $c): array
    {
        return ['id' => $c->id, 'nome' => $c->nome, 'indirizzo' => $c->indirizzo, 'coordinatore' => $c->coordinatore?->nominativo, 'studenti' => (int) $c->iscrizioni_count];
    }

    public static function schedaClasse(array $d): array
    {
        $c = $d['classe'];

        return ['id' => $c->id, 'nome' => $c->nome, 'indirizzo' => $c->indirizzo, 'coordinatore' => $c->coordinatore?->nominativo, 'segretario' => $c->segretario?->nominativo, 'monte_ore' => (int) $c->monteOre(),
            'studenti' => self::tutte($d['alunni'], function ($a) use ($d, $c) {
                $f = $d['frequenza'][$a->id];

                return ['studente' => self::alunno($a), 'gruppo' => $c->gruppoDi($a)?->nome, 'bes' => $a->bes, 'assenze' => $f['assenze'], 'ritardi' => $f['ritardi'], 'uscite' => $f['uscite'], 'da_giustificare' => $f['da_giustificare'], 'ore_perse' => $f['ore'], 'percentuale' => $f['percentuale']];
            }),
            'docenti' => self::tutte($c->cattedre->sortBy('materia.ordine'), fn ($x) => ['docente' => $x->docente->nominativo, 'materia' => self::materia($x->materia), 'ore' => (int) $x->ore_settimanali, 'supplente' => $x->sostituzioni->first()?->supplente->nominativo])];
    }
}
