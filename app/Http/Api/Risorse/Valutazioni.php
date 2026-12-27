<?php

namespace App\Http\Api\Risorse;

use App\Models\Cattedra;
use App\Models\Periodo;
use App\Models\User;
use App\Support\GrigliaVoti;
use App\Support\Valutazione;

/** Voti visti dai docenti della materia, dal coordinatore e dalla dirigenza. */
class Valutazioni extends Risorsa
{
    public static function cattedra(Cattedra $c): array
    {
        return ['id' => $c->id, 'classe' => self::classe($c->classe), 'materia' => self::materia($c->materia), 'nome' => $c->materia_gruppo];
    }

    public static function periodo(Periodo $p): array
    {
        return ['id' => $p->id, 'nome' => $p->nome, 'inizio' => self::giorno($p->inizio), 'fine' => self::giorno($p->fine)];
    }

    public static function griglia(array $d, User $u): array
    {
        $c = $d['cattedra'];
        $modifica = $u->dirigente() || collect($d['griglie'])->contains('scrive', true);
        $tipi = array_keys(config('registro.tipi_voto'));

        return ['cattedra' => self::cattedra($c), 'scelte' => self::voci(GrigliaVoti::scelte(Valutazione::scala($c->classe->ordine, $c->materia->tipo))),
            'periodi' => self::tutte($d['griglie'], fn ($x) => ['periodo' => self::periodo($x['griglia']->periodo), 'chiuso' => $x['chiuso'], 'puo_scrivere' => $x['scrive'], 'studenti' => self::tutte($d['alunni'], function ($a) use ($x, $c, $u, $modifica, $tipi) {
                $gr = $x['griglia'];
                $voti = [];
                foreach ($tipi as $t) {
                    for ($n = 1; $n <= $gr->colonne($t); $n++) {
                        if ($v = $gr->voto($a->id, $t, $n)) {
                            $puo = $modifica && $u->modificaVoto($v) && ($x['scrive'] || $u->dirigente());
                            $voti[] = ['id' => $v->id, 'data' => self::giorno($v->data), 'voto' => $v->testo, 'valore' => $v->valore === null ? null : (float) $v->valore, 'tipo' => $v->tipo, 'peso' => (int) $v->peso, 'descrizione' => $v->descrizione, 'commento' => $v->commento, 'nota_interna' => $puo ? $v->nota_interna : null,
                                'recuperato' => (bool) $v->recuperato, 'colonna' => $n, 'docente' => $v->docente?->nominativo, 'modificabile' => $puo];
                        }
                    }
                }

                return ['studente' => self::alunno($a)] + self::media($gr->media($a->id), $c->classe->ordine, $c->materia->tipo) + ['voti' => $voti];
            })])];
    }

    private static function media(?float $m, string $ordine, string $tipo): array
    {
        return ['media' => $m, 'media_testo' => Valutazione::mediaTesto($m, $ordine, $tipo), 'insufficiente' => Valutazione::insufficiente($m, $ordine, $tipo)];
    }

    public static function quadro(array $d): array
    {
        $ordine = $d['classe']->ordine;
        $materie = $d['materie']->keyBy('id');

        return ['classe' => self::classe($d['classe']), 'periodo' => self::periodo($d['periodo']), 'materie' => self::tutte($d['materie'], self::materia(...)),
            'studenti' => self::tutte($d['alunni'], fn ($a) => ['studente' => self::alunno($a), 'medie' => array_values(collect($d['medie'][$a->id] ?? [])->filter(fn ($m, $id) => $m !== null && isset($materie[$id]))->map(fn ($m, $id) => ['materia_id' => $id] + self::media($m, $ordine, $materie[$id]->tipo))->all())])];
    }
}
