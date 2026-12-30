<?php

namespace App\Http\Api\Risorse;

use App\Models\Alunno;
use App\Models\AttivitaSostegno;
use App\Models\Classe;
use App\Models\EventoAgenda;
use App\Models\Lezione;
use App\Models\Materiale;
use App\Models\User;
use App\Support\Valutazione;

/** Ciò che vedono studenti e genitori: mai la nota interna dei voti, le annotazioni riservate o i dati di altri alunni. */
class Studente extends Risorsa
{
    public static function votiPeriodo(array $p, Classe $c): array
    {
        return ['periodo' => $p['periodo']->nome, 'materie' => self::tutte($p['materie'], fn ($m) => [
            'materia' => self::materia($m['materia']), 'media' => $m['media'], 'media_testo' => Valutazione::mediaTesto($m['media'], $c->ordine, $m['materia']->tipo), 'insufficiente' => Valutazione::insufficiente($m['media'], $c->ordine, $m['materia']->tipo),
            'voti' => self::tutte($m['voti'], fn ($v) => ['id' => $v->id, 'data' => self::giorno($v->data), 'voto' => $v->testo, 'valore' => $v->valore === null ? null : (float) $v->valore, 'tipo' => $v->tipo, 'peso' => (int) $v->peso, 'descrizione' => $v->descrizione, 'commento' => $v->commento, 'recuperato' => (bool) $v->recuperato, 'docente' => $v->docente?->nominativo]),
        ])];
    }

    public static function assenze(array $d, iterable $deroghe): array
    {
        $f = $d['frequenza'];

        return [
            'riepilogo' => ['assenze' => $f['assenze'], 'ritardi' => $f['ritardi'], 'uscite' => $f['uscite'], 'da_giustificare' => $f['da_giustificare'], 'ore' => $f['ore'], 'percentuale' => $f['percentuale']],
            'eventi' => self::tutte($d['eventi'], fn ($e) => ['id' => $e->id, 'data' => self::giorno($e->data), 'tipo' => $e->tipo, 'tipo_testo' => etichetta('tipi_presenza', $e->tipo), 'ora' => $e->ora === null ? null : (int) $e->ora,
                'giustificata' => $e->giustificata(), 'motivazione' => $e->giustificata() ? $e->motivazione : null, 'giustificata_da' => $e->giustificatore?->nominativo, 'giustificata_il' => self::momento($e->giustificata_il)]),
            'singole_ore' => self::tutte($d['singole'], fn ($x) => ['data' => self::giorno($x->data), 'ora' => (int) $x->ora, 'stato' => $x->stato, 'stato_testo' => etichetta('stati_ora', $x->stato)]),
            'puo_giustificare' => $d['giustifica'],
            'deroghe' => self::tutte($deroghe, fn ($r) => ['permesso' => $r->permesso, 'periodo' => $r->periodo]),
        ];
    }

    public static function evento(EventoAgenda $e): array
    {
        return ['id' => $e->id, 'data' => self::giorno($e->data), 'ora' => $e->ora, 'tipo' => $e->tipo, 'titolo' => $e->titolo, 'descrizione' => $e->descrizione, 'materia' => self::materia($e->materia), 'autore' => $e->autore->nominativo, 'elemento_id' => $e->elemento_id];
    }

    public static function lezione(Lezione $l): array
    {
        return ['id' => $l->id, 'data' => self::giorno($l->data), 'ora' => (int) $l->ora, 'materia' => self::materia($l->materia), 'argomento' => $l->argomento, 'docente' => $l->docente->nominativo];
    }

    public static function sostegno(AttivitaSostegno $s): array
    {
        return ['data' => self::giorno($s->data), 'docente' => $s->docente->nominativo, 'testo' => $s->testo];
    }

    public static function note(array $d): array
    {
        return [
            'note' => self::tutte($d['note'], fn ($n) => ['id' => $n->id, 'data' => self::giorno($n->data), 'tipo' => $n->tipo, 'tipo_testo' => etichetta('tipi_nota', $n->tipo), 'testo' => $n->testo, 'provvedimento' => $n->provvedimento, 'autore' => $n->autore->nominativo,
                'riguarda' => $n->alunno_id ? 'studente' : ($n->gruppo ? 'gruppo' : 'classe'), 'gruppo' => $n->alunno_id ? null : $n->gruppo?->nome]),
            'osservazioni' => self::tutte($d['osservazioni'], fn ($o) => ['data' => self::giorno($o->data), 'testo' => $o->testo, 'autore' => $o->autore->nominativo]),
        ];
    }

    public static function materiale(Materiale $m): array
    {
        return ['id' => $m->id, 'titolo' => $m->titolo, 'descrizione' => $m->descrizione, 'materia' => self::materia($m->materia), 'docente' => $m->docente->nominativo, 'link' => $m->link, 'allegati' => self::allegati($m->allegati), 'data' => self::giorno($m->created_at)];
    }

    public static function documenti(array $d): array
    {
        $a = $d['alunno'];

        return [
            'pagelle' => self::tutte($d['letture']->where('tipo', 'pagella')->reverse(), fn ($x) => ['id' => $x['id'], 'titolo' => $x['periodo'], 'data' => self::giorno($x['versione']), 'url' => self::url('file.pagella', [$x['id'], $a])]),
            'anni_passati' => self::tutte($d['archiviati'], fn ($r) => ['id' => $r->id, 'titolo' => 'Anno '.$r->annoScolastico->nome, 'data' => null, 'url' => self::url('file.archivio', $r)]),
            'certificati' => self::tutte($d['certificati'], fn ($c) => ['id' => $c->id, 'titolo' => $c->titolo, 'data' => self::giorno($c->emesso_il), 'url' => self::url('file.certificato', $c)]),
            'competenze' => self::tutte($d['certificazioni'], fn ($c) => ['id' => $c->id, 'titolo' => config("competenze.modelli.{$c->modello}.nome").', '.$c->scrutinio->classe->annoScolastico->nome, 'data' => null, 'url' => self::url('file.competenze', [$c->scrutinio_id, $a])]),
            'della_classe' => self::tutte($d['didattici'], fn ($x) => ['id' => $x->id, 'titolo' => $x->titolo, 'url' => $x->testo ? self::url('file.documento', $x) : null, 'allegati' => self::allegati($x->allegati)]),
            'altri' => self::tutte($d['documenti'], fn ($x) => ['id' => $x->id, 'titolo' => $x->titolo, 'allegati' => self::allegati($x->allegati)]),
            'recuperi' => self::tutte($d['prove'], fn ($p) => ['data' => self::giorno($p->data), 'inizio' => self::ora($p->inizio), 'fine' => self::ora($p->fine), 'materia' => self::materia($p->materia), 'tipo' => $p->tipo, 'tipo_testo' => etichetta('tipi_prova', $p->tipo), 'aula' => $p->aula?->nome]),
            'formazione' => self::tutte(modulo('fsl') ? $a->formazioneLavoro : [], fn ($f) => ['titolo' => $f->titolo, 'ente' => $f->ente, 'dal' => self::giorno($f->dal), 'al' => self::giorno($f->al), 'ore' => $f->ore + 0]),
        ];
    }

    /** Documento dello scrutinio con la lettura di chi chiede. */
    public static function scrutinio(array $x, Alunno $a): array
    {
        return ['tipo' => $x['tipo'], 'id' => $x['id'], 'titolo' => $x['titolo'], 'periodo' => $x['periodo'], 'data' => self::giorno($x['versione']), 'url' => self::url("file.{$x['tipo']}", [$x['id'], $a]),
            'aperto_il' => self::momento($x['lettura']?->aperta_il), 'confermato_il' => self::momento($x['lettura']?->confermata_il)];
    }

    public static function colloqui(array $d, User $u): array
    {
        return [
            'puo_prenotare' => $d['prenota'],
            'disponibilita' => self::tutte($d['disponibilita'], fn ($x) => ['id' => $x->id, 'docente' => $x->docente->nominativo, 'materie' => $d['materie'][$x->docente_id] ?? '', 'data' => self::giorno($x->data), 'inizio' => self::ora($x->inizio), 'fine' => self::ora($x->fine),
                'modalita' => $x->modalita, 'note' => $x->note, 'posti_liberi' => max(0, $x->posti - $x->prenotazioni_count), 'prenotata' => $d['prenotazioni']->contains('disponibilita_id', $x->id)]),
            'prenotazioni' => self::tutte($d['prenotazioni'], fn ($p) => ['id' => $p->id, 'docente' => $p->disponibilita->docente->nominativo, 'data' => self::giorno($p->disponibilita->data), 'inizio' => self::ora($p->disponibilita->inizio), 'fine' => self::ora($p->disponibilita->fine),
                'modalita' => $p->disponibilita->modalita, 'luogo' => $p->disponibilita->luogo, 'sospesa' => ! $p->disponibilita->attiva, 'disdicibile' => $p->disponibilita->data->isFuture() && $p->di($u)]),
        ];
    }
}
