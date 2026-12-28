<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Assemblea;
use App\Models\Classe;
use App\Models\EventoAgenda;
use App\Models\Incarico;
use App\Models\OrarioLezione;
use App\Models\Plesso;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Regole delle assemblee studentesche nelle ore di lezione (art. 13 D.Lgs. 297/1994): una al mese, quella di classe
 * al massimo di due ore, quella di istituto entro le ore di un giorno, nessuna nell'ultimo mese di lezioni.
 */
class Assemblee
{
    public const ORE_CLASSE = 2;

    /** Giorni di preavviso: non li fissa la legge ma il regolamento della scuola. */
    public static function preavviso(): int
    {
        return (int) impostazione('assemblee_preavviso', '5');
    }

    /** @return Collection<int, Classe> classi di cui l'utente è rappresentante degli studenti in carica */
    public function classi(User $u): Collection
    {
        return $u->ruolo !== Ruolo::Studente ? collect() : Classe::correnti()->whereIn('id', Incarico::attivi()->where('user_id', $u->id)->where('tipo', 'rappresentante_studenti')->pluck('classe_id'))->get();
    }

    /** Rappresentante d'istituto in carica: con questa nomina, o eletto fra gli studenti nel Consiglio di istituto. */
    public function istituto(User $u): bool
    {
        return $u->ruolo === Ruolo::Studente && Incarico::attivi()->where('user_id', $u->id)->whereIn('tipo', ['rappresentante_istituto', 'consiglio_istituto'])->exists();
    }

    public function puoChiedere(User $u): bool
    {
        return $u->ruolo === Ruolo::Studente && ($this->istituto($u) || $this->classi($u)->isNotEmpty());
    }

    /** Ultimo giorno utile: dopo comincia il mese conclusivo delle lezioni. */
    public static function ultimoGiorno(): ?Carbon
    {
        $anno = anno_corrente();
        $fine = $anno ? $anno->periodi->max('fine') ?? $anno->fine : null;

        return $fine?->copy()->subMonthNoOverflow();
    }

    /** Lezioni della classe nella settimana, per mostrare chi c'è: giorno => ora => nomi. */
    public function docenti(Classe $c): array
    {
        return $this->lezioni($c)->groupBy('giorno')->map(fn ($g) => $g->groupBy('ora')->map(fn ($o) => $o->map(fn ($l) => $l->cattedra->docente->nominativo.' ('.$l->cattedra->materia->nome.')')->unique()->values()))->toArray();
    }

    private function lezioni(Classe $c): Collection
    {
        return ! modulo('orario') ? collect() : OrarioLezione::correnti()->whereHas('cattedra', fn ($q) => $q->where('classe_id', $c->id))->with(['cattedra.docente.user', 'cattedra.materia'])->orderBy('ora')->get()->toBase();
    }

    /** @return Collection<int, OrarioLezione> lezioni che l'assemblea occupa */
    public function occupate(Assemblea $a): Collection
    {
        return $a->classe ? $this->lezioni($a->classe)->filter(fn ($l) => $l->giorno === $a->data->dayOfWeekIso && $l->ora >= $a->ora && $l->ora <= $a->ora_fine)->values() : collect();
    }

    /** Motivo per cui l'assemblea non si può fare, oppure null. Il preavviso vale solo per chi chiede. */
    public function impedimento(Assemblea $a, bool $preavviso = true): ?string
    {
        if ($m = ModuliFamiglie::giornoSenzaLezioni($a->data)) {
            return $m;
        }
        if ($a->data->lt(today())) {
            return 'La data è già passata.';
        }
        if ($preavviso && $a->data->lt(today()->addDays(self::preavviso()))) {
            return 'Servono almeno '.self::preavviso().' giorni di preavviso: la prima data utile è il '.today()->addDays(self::preavviso())->format('d/m/Y').'.';
        }
        if (($ultimo = self::ultimoGiorno()) && $a->data->gt($ultimo)) {
            return 'Nell\'ultimo mese di lezioni non si possono tenere assemblee: l\'ultimo giorno utile è il '.$ultimo->format('d/m/Y').'.';
        }
        $ore = Plesso::oreDi($a->classe?->sede)->pluck('numero');
        if ($a->ora_fine > $ore->max()) {
            return 'L\'assemblea finirebbe dopo l\'ultima ora di lezione.';
        }
        if ($a->classe) {
            if ($a->durata > self::ORE_CLASSE) {
                return 'L\'assemblea di classe dura al massimo due ore.';
            }
            $lezioni = $this->lezioni($a->classe);
            if ($lezioni->isNotEmpty()) {
                $fatte = $lezioni->where('giorno', $a->data->dayOfWeekIso)->pluck('ora')->unique();
                if (collect(range($a->ora, $a->ora_fine))->diff($fatte)->isNotEmpty()) {
                    return 'In quelle ore la classe non ha lezione.';
                }
            }
        }
        $altra = $this->stesse($a)->whereBetween('data', [$a->data->copy()->startOfMonth()->format('Y-m-d'), $a->data->copy()->endOfMonth()->format('Y-m-d')])->first();
        if ($altra) {
            return 'Si può tenere una sola assemblea al mese: ce n\'è già una '.($altra->stato === 'accolta' ? 'approvata' : 'in attesa').' per il '.$altra->data->format('d/m/Y').'.';
        }

        return null;
    }

    /** Cose da sapere prima di decidere: non impediscono l'assemblea. @return list<string> */
    public function avvertenze(Assemblea $a): array
    {
        $avvisi = [];
        if ($a->classe_id) {
            $giorni = $this->stesse($a)->where('stato', 'accolta')->get()->map(fn ($x) => $x->data->dayOfWeekIso)->unique();
            if ($giorni->all() === [$a->data->dayOfWeekIso]) {
                $avvisi[] = 'Le assemblee precedenti sono state tutte di '.$a->data->translatedFormat('l').': per legge non possono tenersi sempre nello stesso giorno della settimana.';
            }
        }
        foreach (EventoAgenda::with(['materia', 'classe'])->where('tipo', 'verifica')->where('data', $a->data->format('Y-m-d'))->when($a->classe_id, fn ($q, $c) => $q->where('classe_id', $c), fn ($q) => $q->whereIn('classe_id', $this->classiCoinvolte($a)->pluck('id')))
            ->where(fn ($q) => $q->whereNull('ora')->orWhereBetween('ora', [$a->ora, $a->ora_fine]))->limit(10)->get() as $v) {
            $avvisi[] = 'In agenda c\'è una verifica'.($a->classe_id ? '' : ' in '.$v->classe->nome).': '.implode(' - ', array_filter([$v->materia?->nome, $v->titolo])).'.';
        }

        return $avvisi;
    }

    private function stesse(Assemblea $a)
    {
        return Assemblea::valide()->where('anno_scolastico_id', $a->anno_scolastico_id)->where('classe_id', $a->classe_id)->when($a->exists, fn ($q) => $q->whereKeyNot($a->id));
    }

    /** L'assemblea di istituto riguarda le classi delle superiori. */
    public function classiCoinvolte(Assemblea $a): Collection
    {
        return $a->classe ? collect([$a->classe]) : Classe::correnti()->where('ordine', 'secondo_grado')->get();
    }
}
