<?php

namespace App\Http\Api\Risorse;

use App\Models\Classe;
use App\Models\Lezione;
use App\Models\User;
use App\Services\Frequenza;
use Illuminate\Support\Collection;

/** Registro di classe di un giorno, con gli stessi riquadri della pagina. */
class GiornoClasse extends Risorsa
{
    public static function voce(Classe $c): array
    {
        return ['id' => $c->id, 'nome' => $c->nome, 'indirizzo' => $c->indirizzo];
    }

    public static function registro(array $d, User $u, Collection $permessi): array
    {
        $vede = $d['dettagli'];
        $classe = $d['classe'];

        return [
            'classe' => self::classe($classe), 'data' => self::giorno($d['data']), 'chiusura' => $d['chiusura']?->descrizione, 'variazioni' => $d['variazioni']->map->testo->values()->all(),
            'gruppi' => self::tutte($classe->gruppi, fn ($g) => ['id' => $g->id, 'nome' => $g->nome]),
            'puo_firmare' => $d['firma'] && ! $d['data']->isFuture() && ! $d['chiusura'] && ! $d['bloccato'], 'puo_scrivere' => $d['scrive'] && ! $d['data']->isFuture() && ! $d['chiusura'] && ! $d['bloccato'], 'vede_studenti' => $vede,
            'cattedre' => self::tutte($d['cattedre'], fn ($c) => ['id' => $c->id, 'materia' => self::materia($c->materia), 'gruppo_id' => $c->gruppo_id, 'sostegno' => $c->sostegno(), 'studenti_seguiti' => $c->sostegno() ? self::tutte($c->alunniSeguiti, self::alunno(...)) : []]),
            'lezioni' => self::tutte($d['lezioni']->flatten(1), fn ($l) => self::lezione($l, $d, $u)),
            'da_firmare' => self::tutte($d['previste']->sortKeys()->flatMap(fn ($attese, $ora) => $attese->map(fn ($c) => ['ora' => (int) $ora, 'materia' => $c->materia_gruppo, 'docente' => $c->docente->nominativo, 'materia_id' => $c->materia_id, 'gruppo_id' => $c->gruppo_id, 'mia' => $d['cattedre']->contains($c)])), fn ($x) => $x),
            // Chi non insegna nella classe vede gli studenti solo dopo la firma in sostituzione.
            'studenti' => $vede ? self::tutte($d['alunni'], fn ($a) => self::studente($a, $d, $u)) : [],
            'da_giustificare' => $vede ? self::tutte($d['daGiustificare'], fn ($e) => ['id' => $e->id, 'studente' => self::alunno($e->alunno), 'data' => self::giorno($e->data), 'tipo' => $e->tipo, 'ora' => self::intero($e->ora)]) : [],
            'permessi' => self::tutte($permessi, fn ($p) => ['richiesta_id' => $p['richiesta']->id, 'studente' => self::alunno($p['alunno']), 'permesso' => $p['richiesta']->permesso, 'verso' => $p['richiesta']->verso, 'permanente' => $p['richiesta']->codice === 'deroga',
                'registrato' => (bool) $p['evento']?->giustificata(), 'assente' => $p['assente'], 'uscita_autonoma' => $p['richiesta']->verso === 'uscita' && ! $p['alunno']->maggiorenne() ? (bool) $p['alunno']->uscita_autonoma : null]),
            'agenda' => $vede ? self::tutte($d['agenda'], fn ($e) => ['id' => $e->id, 'tipo' => $e->tipo, 'titolo' => $e->titolo, 'materia' => $e->materia_gruppo ?: null, 'autore' => $e->autore->nominativo]) : [],
            'note' => $vede ? self::tutte($d['note'], fn ($n) => ['id' => $n->id, 'riguarda' => $n->alunno?->nominativo ?? ($n->gruppo ? 'Gruppo '.$n->gruppo->nome : 'Tutta la classe'), 'studente' => self::alunno($n->alunno), 'tipo' => $n->tipo, 'testo' => $n->testo, 'provvedimento' => $n->provvedimento, 'autore' => $n->autore->nominativo,
                'solo_docenti' => $n->solo_docenti, 'annullata' => $n->annullata_il !== null, 'annullabile' => $n->annullata_il === null && ($u->dirigenza() || $n->autore_id === $u->id)]) : [],
        ];
    }

    private static function intero(mixed $v): ?int
    {
        return $v === null ? null : (int) $v;
    }

    private static function lezione(Lezione $l, array $d, User $u): array
    {
        return ['id' => $l->id, 'ora' => (int) $l->ora, 'materia' => $l->materia_gruppo ?: null, 'gruppo' => $l->gruppo?->nome, 'docente' => $l->docente->nominativo, 'tipo' => $l->tipo, 'argomento' => $l->argomento, 'educazione_civica' => (bool) $l->educazione_civica, 'orientamento' => (bool) $l->orientamento,
            'annullabile' => $u->dirigenza() || $l->docente_id === $u->docente?->id, 'materiali' => ($d['materiali'][$l->id] ?? collect())->pluck('titolo')->all(),
            'attivita_sostegno' => $l->tipo === 'sostegno' ? self::tutte($d['sostegno'][$l->docente_id.'-'.$l->ora] ?? [], fn ($s) => ['studente' => $s->alunno->nominativo, 'testo' => $s->testo]) : []];
    }

    private static function studente($a, array $d, User $u): array
    {
        $suoi = ($d['eventi'][$a->id] ?? collect())->toBase();
        $e = $suoi->keyBy('tipo');
        $esterne = collect($d['fuori'][$a->id] ?? []);
        $ore = [];
        foreach ($d['lezioni'] as $n => $lezioni) {
            $sue = $lezioni->filter(fn ($x) => $x->riguarda($a, $d['classe']));
            if ($sue->isNotEmpty() && ! $esterne->contains($n)) {
                $ore[] = ['ora' => (int) $n, 'stato' => Frequenza::stato($suoi, $n, $d['oreSingole'][$a->id][$n] ?? null), 'modificabile' => ! $d['chiusura'] && ! $d['bloccato'] && $u->cambiaPresenzaOra($d['classe'], $sue)];
            }
        }

        return [
            'id' => $a->id, 'nominativo' => $a->nominativo, 'data_nascita' => self::giorno($a->data_nascita),
            'stati' => $e->has('assenza') ? ['assente'] : ($e->has('gita') ? ['gita'] : ($e->only(['breve', 'ritardo', 'uscita'])->keys()->sort()->values()->all() ?: ['presente'])),
            'eventi' => self::tutte($suoi, fn ($x) => ['id' => $x->id, 'tipo' => $x->tipo, 'ora' => self::intero($x->ora), 'orario' => $x->orario, 'motivazione' => $x->motivazione, 'giustificata' => $x->giustificata()]),
            'ore' => $ore, 'ore_non_a_scuola' => $esterne->map(fn ($o) => (int) $o)->sort()->values()->all(),
        ];
    }

    public static function scheda(array $d): array
    {
        $a = $d['a'];
        $telefoni = $a->telefono ? [['di' => 'Studente', 'numero' => $a->telefono]] : [];
        foreach ($a->genitori->filter(fn ($g) => filled($g->telefono)) as $g) {
            $telefoni[] = ['di' => $g->nominativo.' ('.$g->pivot->parentela.')', 'numero' => $g->telefono];
        }

        return ['id' => $a->id, 'nominativo' => $a->nominativo, 'data_nascita' => self::giorno($a->data_nascita), 'luogo_nascita' => $a->luogo_nascita ? $a->luogo_nascita.($a->provincia_nascita ? " ({$a->provincia_nascita})" : '') : null, 'telefoni' => $telefoni,
            'deroghe' => self::tutte($d['deroghe'], fn ($r) => ['permesso' => $r->permesso, 'periodo' => $r->periodo])];
    }

    public static function riepilogo(array $d): array
    {
        return ['ore_educazione_civica' => $d['civica'], 'ore_orientamento' => $d['orientamento'], 'materie' => self::tutte($d['materie'], self::materia(...))];
    }

    public static function argomento(Lezione $l): array
    {
        return ['id' => $l->id, 'data' => self::giorno($l->data), 'ora' => (int) $l->ora, 'materia' => $l->materia_gruppo ?: null, 'docente' => $l->docente->nominativo, 'argomento' => $l->argomento];
    }
}
