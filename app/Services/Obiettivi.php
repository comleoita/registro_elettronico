<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Models\ObiettivoApprendimento;
use App\Models\Scrutinio;
use App\Models\User;
use App\Support\TipoScuola;
use Illuminate\Support\Collection;

/** Obiettivi di apprendimento nel documento di valutazione della primaria. La scuola decide se riportarli. */
class Obiettivi
{
    public const MASSIMO = 6;

    public const LUNGHEZZA = 220;

    /** Righe di stampa che stanno in una pagina del documento. */
    private const RIGHE_PAGINA = 54;

    public static function inPagella(): bool
    {
        return (bool) impostazione('obiettivi_pagella');
    }

    public function vede(User $u): bool
    {
        return in_array('primaria', TipoScuola::presenti(), true) && ($u->gestione() || $this->anni($u)->isNotEmpty());
    }

    /** Anni di corso della primaria in cui l'utente insegna. */
    public function anni(User $u): Collection
    {
        return $u->insegnante() ? $this->cattedre($u)->pluck('classe.anno')->unique()->sort()->values() : collect();
    }

    private function cattedre(User $u): Collection
    {
        return $u->cattedreAttive()->filter(fn ($c) => $c->classe->ordine === 'primaria');
    }

    /** Scrivono la dirigenza, la segreteria e chi insegna quella disciplina in quell'anno di corso. */
    public function scrive(User $u, Materia $m, int $anno): bool
    {
        return $u->gestione() || ($u->insegnante() && $this->cattedre($u)->contains(fn ($c) => $c->materia_id === $m->id && $c->classe->anno === $anno));
    }

    /** Discipline di un anno di corso: quelle insegnate quest'anno e quelle dei quadri orari della primaria. */
    public function materie(int $anno): Collection
    {
        $classi = Classe::correnti()->where('ordine', 'primaria')->where('anno', $anno)->with('indirizzoStudio.materie')->get();
        $nomi = ($classi->pluck('indirizzoStudio')->filter()->unique('id')->whenEmpty(fn () => Indirizzo::where('ordine', 'primaria')->with('materie')->get()))->flatMap(fn ($i) => $i->quadro($anno)->pluck('materia'))->unique();
        $insegnate = $classi->flatMap(fn ($c) => $c->materie()->pluck('id'))->unique();

        return Materia::where(fn ($q) => $q->whereIn('nome', $nomi)->orWhereIn('id', $insegnate))->orderBy('ordine')->orderBy('nome')->get()->filter(fn ($m) => self::ammessa($m))->values();
    }

    /** Religione e alternativa hanno una nota a parte. */
    public static function ammessa(Materia $m): bool
    {
        return $m->conVoto() && ! $m->aGiudizio();
    }

    /** @return array<int, list<string>> obiettivi per materia da stampare; quelli di uno scrutinio chiuso non cambiano più */
    public function dello(Scrutinio $s): array
    {
        if ($s->classe->ordine !== 'primaria') {
            return [];
        }

        return $s->chiuso() ? collect($s->obiettivi)->map(fn ($r) => $r)->all() : $this->attuali($s);
    }

    /** @return array<int, list<string>> */
    public function attuali(Scrutinio $s): array
    {
        if (! self::inPagella() || $s->classe->ordine !== 'primaria') {
            return [];
        }

        return ObiettivoApprendimento::where('anno', $s->classe->anno)->get()->mapWithKeys(fn ($o) => [$o->materia_id => $o->del($s->periodo->finale)])->filter()->all();
    }

    /** Divide le discipline in pagine, perché un elenco lungo non esca dal foglio. @return list<list<array{materia: Materia, obiettivi: list<string>}>> */
    public function pagine(Collection $materie, array $obiettivi): array
    {
        $pagine = [];
        $spazio = 0;
        foreach ($materie as $m) {
            if (empty($obiettivi[$m->id])) {
                continue;
            }
            $righe = 1 + array_sum(array_map(fn ($t) => (int) ceil(mb_strlen($t) / 68), $obiettivi[$m->id]));
            if (! $pagine || $spazio + $righe > self::RIGHE_PAGINA) {
                $pagine[] = [];
                $spazio = 0;
            }
            $pagine[count($pagine) - 1][] = ['materia' => $m, 'obiettivi' => $obiettivi[$m->id]];
            $spazio += $righe;
        }

        return $pagine;
    }
}
