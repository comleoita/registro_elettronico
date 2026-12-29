<?php

namespace App\Services;

use App\Models\AssenzaDocente;
use App\Models\Autorizzazione;
use App\Models\Docente;
use App\Models\Incontro;
use App\Models\OraLezione;
use App\Models\Partecipante;
use App\Models\PeriodoEstero;
use App\Models\Richiesta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Un accompagnatore non può essere in due posti: controlli su uscite, assenze, contratti e altri impegni. */
class ControlliUscita
{
    /** Due impegni si sovrappongono se hanno un giorno in comune e, quando durano solo quel giorno, anche l'orario. */
    private static function insieme(array $a, array $b): bool
    {
        if ($a['dal'] > $b['al'] || $b['dal'] > $a['al']) {
            return false;
        }
        if ($a['dal'] !== $a['al'] || $b['dal'] !== $b['al']) {
            return true;
        }

        return ($a['inizio'] ?: '00:00') < ($b['fine'] ?: '24:00') && ($b['inizio'] ?: '00:00') < ($a['fine'] ?: '24:00');
    }

    private static function periodo(object $x): array
    {
        return ['dal' => $x->dal->format('Y-m-d'), 'al' => $x->al->format('Y-m-d'), 'inizio' => $x->inizio, 'fine' => $x->fine];
    }

    /** Periodo di un'assenza o richiesta indicata per ore di lezione. */
    private static function aOre(object $x, ?int $da, ?int $a): array
    {
        $ore = once(fn () => OraLezione::get()->keyBy('numero'));

        return ['dal' => $x->dal->format('Y-m-d'), 'al' => $x->al->format('Y-m-d'), 'inizio' => $da ? $ore->get($da)?->inizio : null, 'fine' => $da ? $ore->get($a ?? $da)?->fine : null];
    }

    /** Altre iniziative attive nello stesso periodo; le bozze solo se richieste. */
    private function altre(array $periodo, ?int $escludi, bool $bozze = false): Collection
    {
        return Autorizzazione::with('accompagnatori')->whereNull('annullata_il')->when(! $bozze, fn ($q) => $q->whereNotNull('approvata_il'))->when($escludi, fn ($q) => $q->whereKeyNot($escludi))
            ->where('dal', '<=', $periodo['al'])->where('al', '>=', $periodo['dal'])->get()
            ->filter(fn ($x) => self::insieme($periodo, self::periodo($x)))->values();
    }

    /**
     * Controlla accompagnatori e studenti di un'iniziativa già composta.
     *
     * @return array{errori: list<string>, avvisi: list<string>}
     */
    public function iniziativa(Autorizzazione $a): array
    {
        $a->load(['accompagnatori', 'alunni']);
        $p = self::periodo($a);
        $errori = $avvisi = [];
        $altre = $this->altre($p, $a->id, true);
        $ids = $a->accompagnatori->pluck('id');
        $assenze = AssenzaDocente::whereIn('docente_id', $ids)->where('dal', '<=', $p['al'])->where('al', '>=', $p['dal'])
            ->where(fn ($q) => $q->whereNull('autorizzazione_id')->when($a->id, fn ($w) => $w->orWhere('autorizzazione_id', '!=', $a->id)))->with('richiesta')->get();
        foreach ($a->accompagnatori as $d) {
            foreach ($altre as $x) {
                if ($x->accompagnatori->contains('id', $d->id)) {
                    $x->approvata_il ? $errori[] = "{$d->nominativo} accompagna già \"{$x->titolo}\" ({$x->periodo})." : $avvisi[] = "{$d->nominativo} è anche nella bozza \"{$x->titolo}\" ({$x->periodo}).";
                }
            }
            if (! $this->inServizio($d, $a->dal, $a->al)) {
                $errori[] = "{$d->nominativo} non ha un contratto valido per tutto il periodo.";
            }
            foreach ($assenze->where('docente_id', $d->id)->whereNull('autorizzazione_id') as $x) {
                // La richiesta di gita per una delle stesse classi riguarda questa uscita.
                $questa = $x->motivo === 'gita' && in_array($x->richiesta?->classe_id, $a->classi ?? [], true);
                if (! $questa && self::insieme($p, self::aOre($x, $x->ora_da, $x->ora_a))) {
                    $errori[] = "{$d->nominativo} risulta assente: ".mb_strtolower(etichetta('motivi_assenza_docente', $x->motivo)).', '.($x->dal->eq($x->al) ? $x->dal->format('d/m/Y') : 'dal '.$x->dal->format('d/m/Y').' al '.$x->al->format('d/m/Y')).'.';
                }
            }
        }
        foreach ($altre->whereNotNull('approvata_il') as $x) {
            $comuni = $x->alunni()->whereIn('alunni.id', $a->alunni->pluck('id'))->count();
            if ($comuni) {
                $errori[] = ($comuni === 1 ? 'Uno studente partecipa' : "$comuni studenti partecipano")." già a \"{$x->titolo}\" ({$x->periodo}).";
            }
        }

        foreach (PeriodoEstero::whereIn('alunno_id', $a->alunni->pluck('id'))->where('dal', '<=', $p['al'])->where('al', '>=', $p['dal'])->with('alunno')->get() as $x) {
            $errori[] = "{$x->alunno->nominativo} in quei giorni è all'estero ({$x->destinazione}).";
        }

        return ['errori' => array_values(array_unique($errori)), 'avvisi' => [...$avvisi, ...$this->impegni($a, $p, $ids)]];
    }

    private function inServizio(Docente $d, Carbon $dal, Carbon $al): bool
    {
        for ($g = $dal->copy(); $g <= $al; $g->addDay()) {
            if (! $d->inServizio($g)) {
                return false;
            }
        }

        return true;
    }

    /** Riunioni e incontri non impediscono l'uscita, ma vanno spostati o coperti. */
    private function impegni(Autorizzazione $a, array $p, Collection $docenti): array
    {
        $utenti = $a->accompagnatori->pluck('nominativo', 'user_id');
        $con = fn ($x) => self::insieme($p, ['dal' => $x->data->format('Y-m-d'), 'al' => $x->data->format('Y-m-d'), 'inizio' => $x->inizio, 'fine' => $x->fine]);
        $riunioni = Partecipante::with('riunione')->whereIn('user_id', $utenti->keys())->whereHas('riunione', fn ($q) => $q->where('stato', '!=', 'annullata')->whereBetween('data', [$p['dal'], $p['al']]))->get()
            ->filter(fn ($x) => $con($x->riunione))->map(fn ($x) => "{$utenti[$x->user_id]} è convocato alla riunione \"{$x->riunione->titolo}\" del {$x->riunione->data->format('d/m/Y')}.");
        $incontri = Incontro::with(['attivita.docenti'])->whereBetween('data', [$p['dal'], $p['al']])->whereHas('attivita.docenti', fn ($q) => $q->whereIn('docenti.id', $docenti))->get()->filter($con)
            ->flatMap(fn ($i) => $i->attivita->docenti->whereIn('id', $docenti)->map(fn ($d) => "{$d->nominativo} ha un incontro di \"{$i->attivita->titolo}\" il {$i->data->format('d/m/Y')}."));

        return $riunioni->concat($incontri)->unique()->values()->all();
    }

    /** Motivo per cui un docente non può essere in gita, in ferie o in permesso nel periodo chiesto, oppure null. */
    public function richiesta(Richiesta $r, Docente $d): ?string
    {
        $p = self::aOre($r, $r->ora, $r->ora_fine);
        foreach ($this->altre($p, null) as $x) {
            if ($x->accompagnatori->contains('id', $d->id) && ! ($r->codice === 'gita' && in_array($r->classe_id, $x->classi, true))) {
                return "{$d->nominativo} è accompagnatore di \"{$x->titolo}\" ({$x->periodo}).";
            }
        }
        if ($r->codice !== 'gita') {
            return null;
        }
        $altra = AssenzaDocente::where('docente_id', $d->id)->whereNull('autorizzazione_id')->where(fn ($q) => $q->whereNull('richiesta_id')->when($r->id, fn ($w) => $w->orWhere('richiesta_id', '!=', $r->id)))
            ->where('dal', '<=', $p['al'])->where('al', '>=', $p['dal'])->get()->first(fn ($x) => self::insieme($p, self::aOre($x, $x->ora_da, $x->ora_a)));

        return $altra ? "{$d->nominativo} risulta già assente in quel periodo: ".mb_strtolower(etichetta('motivi_assenza_docente', $altra->motivo)).'.' : null;
    }

    /** Uscite pubblicate che il docente accompagna in un periodo: se si assenta serve un altro accompagnatore. */
    public function accompagna(AssenzaDocente $x): Collection
    {
        return $this->altre(self::aOre($x, $x->ora_da, $x->ora_a), null)->filter(fn ($a) => $a->accompagnatori->contains('id', $x->docente_id))->values();
    }
}
