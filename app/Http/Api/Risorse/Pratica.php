<?php

namespace App\Http\Api\Risorse;

use App\Models\Modulo;
use App\Models\Richiesta;
use App\Models\User;
use App\Support\Campi;

/** Moduli online e richieste. Risposte, allegati e storico solo a chi può leggerli anche nella pagina. */
class Pratica extends Risorsa
{
    public static function modulo(Modulo $m): array
    {
        return ['id' => $m->id, 'codice' => $m->codice, 'nome' => $m->nome, 'istruzioni' => $m->istruzioni];
    }

    /** Domande di moduli e consultazioni. */
    public static function domande(?array $campi): array
    {
        return self::tutte(Campi::normalizza($campi), fn ($c) => ['id' => $c['id'], 'tipo' => $c['tipo'], 'testo' => $c['etichetta'], 'obbligatoria' => (bool) $c['obbligatorio'], 'opzioni' => array_values($c['opzioni'])]);
    }

    public static function daCompilare(array $d): array
    {
        $m = $d['modulo'];

        return self::modulo($m) + [
            'regole' => $m->orario() ? ($m->regoleTesto() ?: null) : null, 'campi' => self::domande($m->campi), 'allegati_richiesti' => $m->allegati_richiesti, 'allegati_obbligatori' => (bool) $m->allegati_obbligatori,
            'studenti' => self::tutte($d['studenti'], self::alunno(...)), 'classi' => self::voci($d['classi']), 'classe_obbligatoria' => (bool) $m->classeObbligatoria(), 'colleghi' => self::voci($d['colleghi']),
            'ore' => self::tutte($d['ore'], fn ($o) => ['numero' => $o->numero, 'inizio' => self::ora($o->inizio), 'fine' => self::ora($o->fine)]),
        ];
    }

    public static function riga(Richiesta $r): array
    {
        return ['id' => $r->id, 'titolo' => $r->titolo, 'codice' => $r->codice, 'stato' => $r->stato, 'esito' => $r->esito, 'stato_testo' => $r->stato_testo, 'studente' => $r->alunno?->nominativo, 'classe' => $r->classe?->nome, 'inviata_da' => $r->autore->nominativo, 'inviata_il' => self::momento($r->created_at), 'periodo' => $r->periodo ?: null, 'orario' => $r->permesso ?: null];
    }

    public static function richiesta(array $d, User $u, bool $archiviabile): array
    {
        $r = $d['r'];
        $letta = $d['riservata'];
        $approva = fn (string $di, $a, bool $nota) => ['di' => $di, 'esito' => $a->esito, 'data' => self::momento($a->decisa_il), 'nota' => $nota ? $a->nota : null, 'approvate' => null, 'totale' => null];
        $docenti = $r->approvazioni->whereNotNull('user_id');
        $approvazioni = self::tutte($r->approvazioni->whereNull('user_id'), fn ($a) => $approva('Ufficio dirigenza', $a, false));
        if (! $u->famiglia()) {
            $approvazioni = [...$approvazioni, ...self::tutte($docenti, fn ($a) => $approva($a->user->nominativo, $a, $r->stato === 'inviata'))];
        } elseif ($docenti->isNotEmpty()) {
            // Alla famiglia interessa quanti hanno approvato, non chi.
            $approvazioni[] = ['di' => 'Docenti', 'esito' => null, 'data' => null, 'nota' => null, 'approvate' => $docenti->where('esito', 'accolta')->count(), 'totale' => $docenti->count()];
        }

        return self::riga($r) + [
            'dal' => self::giorno($r->dal), 'al' => self::giorno($r->al), 'ora' => $r->ora === null ? null : (int) $r->ora, 'riservata' => $letta,
            'risposte' => $letta ? self::tutte($r->lette(), fn ($x) => ['domanda' => $x[0], 'risposta' => $x[1]]) : [], 'allegati' => $letta ? self::allegati($r->allegati) : [],
            'storico' => $letta ? self::tutte($r->passaggi, fn ($p) => ['stato' => Richiesta::STATI[$p->stato], 'data' => self::momento($p->created_at), 'da' => $p->user?->nominativo, 'nota' => $p->nota]) : [],
            'approvazioni' => $approvazioni, 'pdf' => $letta ? self::url('file.richiesta', $r) : null, 'annullabile' => $r->autore_id === $u->id && $r->annullabile(),
            'decidibile' => $d['decide'] && in_array($r->stato, ['inviata', 'accolta', 'respinta'], true) && ! $d['registrata'], 'archiviabile' => $archiviabile, 'usata_nel_registro' => (bool) $d['registrata'],
        ];
    }
}
