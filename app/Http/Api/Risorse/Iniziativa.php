<?php

namespace App\Http\Api\Risorse;

use App\Models\Autorizzazione;
use App\Models\Classe;
use App\Models\User;
use Illuminate\Support\Collection;

/** Uscite ed eventi da autorizzare. */
class Iniziativa extends Risorsa
{
    private static function base(Autorizzazione $a): array
    {
        return ['id' => $a->id, 'titolo' => $a->titolo, 'tipo' => $a->tipo, 'tipo_testo' => Autorizzazione::TIPI[$a->tipo], 'dal' => self::giorno($a->dal), 'al' => self::giorno($a->al), 'periodo' => $a->periodo, 'scadenza' => self::giorno($a->scadenza), 'stato' => $a->stato];
    }

    private static function esito(string $e): array
    {
        return ['esito' => $e, 'esito_testo' => Autorizzazione::ESITI[$e]];
    }

    private static function risposte(Collection $r, bool $note): array
    {
        return self::tutte($r, fn ($x) => ['autorizza' => (bool) $x->esito, 'da' => $x->come === 'carta' ? 'Modulo su carta' : $x->user?->nominativo, 'data' => self::momento($x->created_at), 'nota' => $note ? $x->nota : null]);
    }

    public static function perFamiglia(Autorizzazione $a): array
    {
        return self::base($a) + ['aperta' => $a->aperta(), 'studenti' => self::tutte($a->alunni, fn ($s) => ['studente' => self::alunno($s)] + self::esito(Autorizzazione::esito($a->risposte->where('alunno_id', $s->id))))];
    }

    public static function famiglia(array $d, User $u): array
    {
        $a = $d['a'];
        $classi = Classe::whereIn('id', $d['studenti']->pluck('pivot.classe_id')->filter())->get()->keyBy('id');

        return self::base($a) + ['aperta' => $a->aperta(), 'allegati' => self::allegati($a->allegati), 'studenti' => self::tutte($d['studenti'], function ($s) use ($a, $classi, $u) {
            $c = $classi->get($s->pivot->classe_id);
            $sue = $a->risposte->where('alunno_id', $s->id);

            return ['studente' => self::alunno($s), 'classe' => $c?->nome, 'testo' => $a->testoPer($s, $c)] + self::esito(Autorizzazione::esito($sue))
                + ['risposte' => self::risposte($sue, false), 'puo_rispondere' => $a->aperta() && Autorizzazione::puoFirmare($u, $s), 'pdf' => $sue->isNotEmpty() ? self::url('file.autorizzazione', [$a, $s]) : null];
        })];
    }

    public static function perPersonale(Autorizzazione $a, User $u): array
    {
        $visibili = $a->vedeTutti($u) ? null : $a->classiVisibili($u);
        $miei = $a->alunni->filter(fn ($s) => $visibili === null || $visibili->contains($s->pivot->classe_id));
        $n = $a->esiti()->only($miei->pluck('id'))->countBy();

        return self::base($a) + ['autore' => $a->autore->nominativo, 'studenti' => $miei->count(), 'autorizzati' => $n['autorizzato'] ?? 0, 'senza_risposta' => $n['manca'] ?? 0, 'da_chiarire' => $n['contrasto'] ?? 0];
    }

    public static function personale(array $d): array
    {
        $a = $d['a'];
        $risposte = $a->risposte->groupBy('alunno_id');

        return self::base($a) + ['autore' => $a->autore->nominativo, 'orario' => $a->orario, 'luogo' => $a->luogo, 'accompagnatori' => $a->elenco_accompagnatori, 'testo' => $a->testoPer(), 'allegati' => self::allegati($a->allegati),
            'motivo_rifiuto' => $a->motivo_rifiuto && ! $a->approvata_il && ! $a->inviata_il ? $a->motivo_rifiuto : null, 'da_approvare' => $d['approva'],
            'classi' => self::tutte($d['classi'], fn ($g) => ['classe' => self::classe($g['classe']), 'studenti' => self::tutte($g['alunni'], fn ($s) => ['studente' => self::alunno($s)] + self::esito($d['esiti'][$s->id]) + ['risposte' => $d['tutti'] ? self::risposte($risposte[$s->id] ?? collect(), true) : []])]),
        ];
    }
}
