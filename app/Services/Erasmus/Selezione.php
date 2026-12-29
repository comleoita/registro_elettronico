<?php

namespace App\Services\Erasmus;

use App\Models\Alunno;
use App\Models\Erasmus\Avviso;
use App\Models\Erasmus\Candidatura;
use App\Models\Erasmus\Partecipante;
use App\Models\User;
use App\Services\Notifiche;
use App\Services\Protocollo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Avviso, candidature, punteggi e graduatoria. */
class Selezione
{
    public function __construct(private Notifiche $notifiche, private Protocollo $protocollo) {}

    private function errore(string $testo): never
    {
        throw ValidationException::withMessages(['avviso' => $testo]);
    }

    public function pubblica(Avviso $a): void
    {
        abort_if($a->pubblicato_il, 422, 'L\'avviso è già pubblicato.');
        if (! $a->criteri) {
            $this->errore('Scrivi almeno un criterio con il suo punteggio: chi si candida deve conoscerlo prima.');
        }
        if ($a->scade_il < today()) {
            $this->errore('Il termine per candidarsi è già passato.');
        }
        $a->update(['pubblicato_il' => now()]);
        $this->protocollo->evento('avviso_erasmus', $a, inCoda: true);
        $this->notifiche->invia($this->destinatari($a), 'erasmus', "Avviso di selezione: {$a->titolo}", "Ci si candida fino al {$a->scade_il->format('d/m/Y')}.", route('erasmus.avvisi.show', $a));
    }

    /** @return Collection<int, int> utenti a cui l'avviso è rivolto */
    public function destinatari(Avviso $a): Collection
    {
        if ($a->destinatari !== 'alunni') {
            $ruoli = ['docenti' => ['docente', 'vicedirigente'], 'ata' => ['ata', 'segreteria', 'dsga'], 'personale' => ['docente', 'vicedirigente', 'ata', 'segreteria', 'dsga']][$a->destinatari];

            return User::where('attivo', true)->whereIn('ruolo', $ruoli)->pluck('id');
        }
        $oggi = today()->format('Y-m-d');
        $alunni = Alunno::whereHas('iscrizioni', fn ($q) => $q->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi))->whereHas('classe', fn ($c) => $c->correnti())->when($a->classi, fn ($w, $c) => $w->whereIn('classe_id', $c)))->with('genitori:id,user_id')->get(['id', 'user_id']);

        return $alunni->flatMap(fn ($x) => [$x->user_id, ...$x->genitori->pluck('user_id')])->filter()->unique()->values();
    }

    /** Nuova candidatura, oppure correzione di quella già inviata finché l'avviso è aperto. */
    public function candida(Avviso $a, array $dati, User $u, ?Alunno $alunno): Candidatura
    {
        abort_unless($a->stato === 'aperto', 422, 'L\'avviso non accetta candidature.');
        // Lo studente minorenne la prepara, un genitore la conferma.
        $valida = $alunno ? Partecipante::firma($u, $alunno) : true;
        $chi = $alunno ? ['alunno_id' => $alunno->id] : ['user_id' => $u->id];
        $c = DB::transaction(function () use ($a, $chi, $dati, $u, $valida) {
            $c = $a->candidature()->firstOrNew($chi);
            $c->fill($dati + ['inviata_da' => $u->id, 'ritirata_il' => null, 'confermata_il' => $valida ? now() : null, 'confermata_da' => $valida ? $u->id : null]);
            $c->codice ??= $this->codice($a);
            $c->save();

            return $c;
        });
        if ($valida) {
            $this->protocollo->evento('candidatura_erasmus', $c);
        } else {
            $this->notifiche->invia($alunno->genitori()->pluck('genitori.user_id'), 'erasmus', 'Candidatura da confermare', "{$alunno->nome} si candida a \"{$a->titolo}\": serve la tua conferma entro il {$a->scade_il->format('d/m/Y')}.", route('erasmus.avvisi.show', $a));
        }

        return $c;
    }

    /** Codice con cui il candidato si riconosce nella graduatoria senza mostrare il nome agli altri. */
    private function codice(Avviso $a): string
    {
        do {
            $c = 'C'.$a->id.'-'.Str::upper(Str::random(4));
        } while (Candidatura::where('codice', $c)->exists());

        return $c;
    }

    public function conferma(Candidatura $c, User $u): void
    {
        abort_unless($c->avviso->stato === 'aperto' && ! $c->confermata_il && ! $c->ritirata_il, 422, 'La candidatura non si può più confermare.');
        $c->update(['confermata_il' => now(), 'confermata_da' => $u->id]);
        $this->protocollo->evento('candidatura_erasmus', $c);
    }

    /** @param array<int, float|string> $punti uno per criterio */
    public function valuta(Candidatura $c, array $punti, array $altro): void
    {
        abort_unless($c->avviso->stato === 'valutazione', 422, 'I punteggi si assegnano dopo il termine per candidarsi e prima della graduatoria.');
        $c->update($altro + ['punti' => $punti, 'totale' => array_sum($punti)]);
    }

    /** Prova della graduatoria, senza salvarla. @return Collection<int, Candidatura> con posizione ed esito */
    public function ordina(Avviso $a): Collection
    {
        $tutte = $a->candidature()->valide()->with(['alunno.iscrizioneCorrente.classe', 'user'])->get();
        [$idonee, $fuori] = $tutte->partition(fn ($c) => ! $c->esclusa && $c->totale !== null && $c->totale >= $a->soglia);
        $ordinate = $idonee->sort(fn ($x, $y) => [$y->totale, $x->precedenza ?? 9999, $x->id] <=> [$x->totale, $y->precedenza ?? 9999, $y->id])->values();
        $n = 0;
        foreach ($ordinate as $i => $c) {
            $c->posizione = $i + 1;
            $c->esito = $c->esito === 'rinuncia' ? 'rinuncia' : ($n < $a->posti ? 'ammesso' : 'riserva');
            $n += $c->esito === 'ammesso' ? 1 : 0;
        }
        $fuori->each(fn ($c) => $c->forceFill(['posizione' => null, 'esito' => 'non_idoneo']));

        return $ordinate->concat($fuori->sortBy('id'))->values();
    }

    /** Pubblica la graduatoria provvisoria: tutti valutati e nessuna parità da sciogliere. */
    public function graduatoria(Avviso $a): void
    {
        abort_unless($a->stato === 'valutazione', 422, 'La graduatoria si pubblica dopo il termine per candidarsi.');
        $elenco = $this->ordina($a);
        if ($elenco->isEmpty()) {
            $this->errore('Non ci sono candidature valide.');
        }
        if ($elenco->contains(fn ($c) => ! $c->esclusa && $c->totale === null)) {
            $this->errore('Mancano i punteggi di alcune candidature.');
        }
        $pari = $elenco->where('posizione', '!=', null)->groupBy(fn ($c) => $c->totale.'|'.($c->precedenza ?? ''))->first(fn ($g) => $g->count() > 1);
        if ($pari) {
            $this->errore('Parità fra '.$pari->pluck('nominativo')->join(', ', ' e ').': scrivi per ognuno l\'ordine di precedenza, secondo i criteri dell\'avviso.');
        }
        DB::transaction(function () use ($a, $elenco) {
            $elenco->each->save();
            $a->update(['graduatoria_il' => now()]);
        });
        $this->avvisaCandidati($a, 'Graduatoria provvisoria', "\"{$a->titolo}\": reclami entro il {$a->reclami_entro}.");
    }

    /** Dopo un reclamo accolto si torna alla valutazione. */
    public function rivedi(Avviso $a): void
    {
        abort_unless($a->stato === 'provvisoria', 422, 'Solo la graduatoria provvisoria si può rivedere.');
        $a->update(['graduatoria_il' => null]);
    }

    /** Graduatoria definitiva: gli ammessi entrano nella mobilità, se è già stata indicata. */
    public function definitiva(Avviso $a): void
    {
        abort_unless($a->stato === 'provvisoria', 422, 'Prima va pubblicata la graduatoria provvisoria.');
        DB::transaction(function () use ($a) {
            $a->update(['definitiva_il' => now()]);
            $a->candidature()->where('esito', 'ammesso')->get()->each(fn ($c) => $this->iscrivi($c));
        });
        $this->protocollo->evento('graduatoria_erasmus', $a, inCoda: true);
        $this->avvisaCandidati($a, 'Graduatoria definitiva', "\"{$a->titolo}\": guarda il tuo esito.");
    }

    private function iscrivi(Candidatura $c): void
    {
        $m = $c->avviso->mobilita;
        if ($m && $m->stato === 'programmata') {
            $m->partecipanti()->firstOrCreate(array_filter(['alunno_id' => $c->alunno_id, 'user_id' => $c->user_id]), ['candidatura_id' => $c->id]);
        }
    }

    /** Chi rinuncia lascia il posto alla prima riserva. Restituisce chi subentra. */
    public function rinuncia(Candidatura $c): ?Candidatura
    {
        $a = $c->avviso;
        if (in_array($a->stato, ['aperto', 'valutazione'], true)) {
            $c->update(['ritirata_il' => now()]);

            return null;
        }
        abort_unless(in_array($c->esito, ['ammesso', 'riserva'], true), 422, 'La candidatura non è in graduatoria.');
        $p = Partecipante::where('candidatura_id', $c->id)->with('mobilita')->first();
        abort_if($p && $p->mobilita->valida(), 422, 'La mobilità è già confermata: la rinuncia la registra il referente.');

        return DB::transaction(function () use ($a, $c, $p) {
            $ammesso = $c->esito === 'ammesso';
            $c->update(['esito' => 'rinuncia']);
            $p?->delete();
            $prossima = $ammesso ? $a->candidature()->valide()->where('esito', 'riserva')->orderBy('posizione')->first() : null;
            if ($prossima) {
                $prossima->update(['esito' => 'ammesso']);
                if ($a->definitiva_il) {
                    $this->iscrivi($prossima);
                }
                $this->notifiche->invia($this->interessati($prossima), 'erasmus', 'Sei tra gli ammessi', "Si è liberato un posto per \"{$a->titolo}\".", route('erasmus.avvisi.show', $a));
            }

            return $prossima;
        });
    }

    /** @return Collection<int, int> */
    private function interessati(Candidatura $c): Collection
    {
        return collect([$c->user_id, $c->alunno?->user_id, ...($c->alunno?->genitori()->pluck('genitori.user_id') ?? [])])->filter();
    }

    private function avvisaCandidati(Avviso $a, string $titolo, string $testo): void
    {
        $this->notifiche->invia($a->candidature()->valide()->with('alunno')->get()->flatMap(fn ($c) => $this->interessati($c)), 'erasmus', $titolo, $testo, route('erasmus.avvisi.show', $a));
    }
}
