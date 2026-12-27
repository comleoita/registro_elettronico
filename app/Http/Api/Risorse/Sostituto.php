<?php

namespace App\Http\Api\Risorse;

use App\Models\SupplenzaOraria;
use App\Models\VariazioneOrario;
use App\Services\Sostituzioni;

class Sostituto extends Risorsa
{
    public static function assegnata(SupplenzaOraria $s): array
    {
        return ['id' => $s->id, 'data' => self::giorno($s->data), 'ora' => (int) $s->ora, 'classe' => self::classe($s->classe), 'al_posto_di' => $s->docenteAssente?->nominativo];
    }

    private static function docenti(iterable $elenco): array
    {
        return self::tutte($elenco, fn ($d) => ['codice' => (string) $d->id, 'nome' => $d->nominativo]);
    }

    private static function variazione(VariazioneOrario $v): array
    {
        return ['id' => $v->id, 'classe' => self::classe($v->classe), 'tipo' => $v->tipo, 'testo' => $v->testo];
    }

    public static function quadro(array $d): array
    {
        $q = $d['q'];

        return [
            'data' => self::giorno($q->data), 'chiusura' => $q->chiusura,
            'assenti' => self::tutte($q->assenti, fn ($a) => ['docente' => $a->docente->nominativo, 'motivo' => etichetta('motivi_assenza_docente', $a->motivo), 'ore' => $a->ora_da === null ? null : $a->ore, 'al' => self::giorno($a->al)]),
            'righe' => self::tutte($d['righe'], fn ($r) => [
                'ora' => (int) $r->ora, 'classe' => $r->nome, 'aula' => $r->locale, 'materia' => $r->materia, 'assenti' => self::tutte($r->assenze, fn ($a) => $a->docente->nominativo), 'cattedra_id' => $r->cattedra_id, 'stato' => $r->stato, 'stato_testo' => Sostituzioni::STATI[$r->stato], 'nota' => $r->nota ?: null,
                'sostituzione' => $r->supplenza ? ['id' => $r->supplenza->id, 'docente' => $r->supplenza->supplente->nominativo, 'tipo' => etichetta('tipi_supplenza', $r->supplenza->tipo), 'automatica' => (bool) $r->supplenza->automatica, 'avvisato' => $r->supplenza->avvisato_il !== null] : null,
                'scelte' => $r->stato === 'scoperta' ? array_values(collect($q->scelte($r))->map(fn ($docenti, $gruppo) => ['gruppo' => $gruppo, 'docenti' => self::docenti($docenti)])->all()) : [],
            ]),
            'da_avvisare' => $d['daAvvisare'], 'disposizione' => array_values($d['disposizione']->map(fn ($docenti, $ora) => ['ora' => (int) $ora, 'docenti' => $docenti->pluck('nominativo')->values()->all()])->all()),
            'variazioni' => self::tutte($q->variazioni, self::variazione(...)), 'proposte' => self::tutte($d['proposte'], self::variazione(...)), 'classi' => self::voci($d['classi']), 'docenti' => self::voci($d['docenti']),
        ];
    }

    public static function assenze(array $d): array
    {
        return ['data' => self::giorno($d['data']), 'assenze' => self::tutte($d['assenti'], fn ($a) => ['id' => $a->id, 'docente' => $a->docente->nominativo, 'dal' => self::giorno($a->dal), 'al' => self::giorno($a->al), 'ore' => $a->ora_da === null ? null : $a->ore, 'motivo' => etichetta('motivi_assenza_docente', $a->motivo), 'eliminabile' => $a->autorizzazione_id === null]),
            'docenti' => self::docenti($d['tutti']), 'motivi' => self::voci(config('registro.motivi_assenza_docente'))];
    }
}
