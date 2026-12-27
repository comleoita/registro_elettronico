<?php

namespace App\Http\Api\Risorse;

use App\Models\Attivita;
use App\Models\Incontro;

/** Attività extrascolastiche. */
class Extra extends Risorsa
{
    private static function frequenza(array $f): array
    {
        return ['minuti_frequentati' => (int) $f['frequentati'], 'minuti_totali' => (int) $f['totale'], 'percentuale' => $f['percentuale']];
    }

    private static function incontro(Incontro $i): array
    {
        return ['id' => $i->id, 'data' => self::giorno($i->data), 'inizio' => self::ora($i->inizio), 'fine' => self::ora($i->fine), 'aula' => $i->aula?->nome];
    }

    private static function testo(Attivita $a): array
    {
        return ['id' => $a->id, 'titolo' => $a->titolo, 'descrizione' => $a->descrizione === null ? null : (string) $a->descrizione, 'dal' => self::giorno($a->dal), 'al' => self::giorno($a->al), 'referente' => $a->referente->nominativo];
    }

    public static function studente(array $d): array
    {
        return ['studente' => self::alunno($d['alunno']), 'attivita' => self::tutte($d['attivita'], function ($a) use ($d) {
            $io = $a->alunni->firstWhere('id', $d['alunno']->id);

            return self::testo($a) + ['luogo' => $a->luogo] + self::frequenza($a->frequenze()[$io->id]) + ['incontri' => self::tutte($a->incontri->filter(fn ($i) => $i->riguarda($io)), function ($i) use ($io) {
                $minuti = $i->registrato_il ? (int) ($i->presenze->firstWhere('alunno_id', $io->id)?->minuti ?? 0) : null;

                return self::incontro($i) + ['argomento' => $i->argomento, 'presente' => $minuti === null ? null : $minuti > 0, 'minuti' => $minuti];
            })];
        }), 'attestati' => self::tutte($d['attestati'], fn ($x) => ['id' => $x->id, 'attivita' => $x->attivita->titolo, 'anno' => $x->annoScolastico->nome, 'emesso_il' => self::giorno($x->emesso_il), 'pdf' => self::url('file.attestato', $x)])];
    }

    public static function riga(Attivita $a): array
    {
        return ['id' => $a->id, 'titolo' => $a->titolo, 'dal' => self::giorno($a->dal), 'al' => self::giorno($a->al), 'referente' => $a->referente->nominativo, 'studenti' => (int) $a->alunni_count, 'incontri' => (int) $a->incontri_count, 'conclusa' => $a->conclusa_il !== null];
    }

    public static function scheda(Attivita $a): array
    {
        $frequenze = $a->frequenze();

        return self::testo($a) + ['docenti' => $a->docenti->pluck('nominativo')->values()->all(), 'luogo' => $a->luogo, 'conclusa' => $a->conclusa_il !== null,
            'incontri' => self::tutte($a->incontri, fn ($i) => self::incontro($i) + ['gruppo' => $i->gruppo?->nome, 'argomento' => $i->argomento, 'registrato' => $i->registrato_il !== null]),
            'studenti' => self::tutte($a->alunni, fn ($x) => ['studente' => self::alunno($x), 'classe' => $x->classe?->nome, 'gruppo' => $a->gruppi->firstWhere('id', $x->pivot->gruppo_id)?->nome] + self::frequenza($frequenze[$x->id]))];
    }

    public static function appello(array $d): array
    {
        $i = $d['incontro'];
        $presenze = $i->presenze->keyBy('alunno_id');

        return ['id' => $i->id, 'attivita' => $d['attivita']->titolo, 'data' => self::giorno($i->data), 'inizio' => self::ora($i->inizio), 'fine' => self::ora($i->fine), 'minuti' => $i->minuti, 'argomento' => $i->argomento, 'registrato' => $i->registrato_il !== null,
            'modificabile' => $d['puoFirmare'] && ! $d['attivita']->conclusa_il && $i->data <= today(),
            'studenti' => self::tutte($d['alunni'], fn ($a) => ['studente' => self::alunno($a), 'classe' => $a->classe?->nome, 'minuti' => $i->registrato_il ? (int) ($presenze[$a->id]->minuti ?? 0) : null])];
    }
}
