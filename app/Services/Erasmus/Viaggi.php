<?php

namespace App\Services\Erasmus;

use App\Models\AssenzaDocente;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Partecipante;
use App\Models\PeriodoEstero;
use App\Models\User;
use App\Services\Notifiche;
use App\Services\ScuolaLavoro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Conferma, annullamento e conclusione di una mobilità, con gli effetti su registro e sostituzioni. */
class Viaggi
{
    public function __construct(private Regole $regole, private Notifiche $notifiche) {}

    public function conferma(Mobilita $m): void
    {
        abort_unless($m->stato === 'programmata', 422, 'La mobilità non è più in programma.');
        if ($errori = $this->regole->mobilita($m)['errori']) {
            throw ValidationException::withMessages(['mobilita' => $errori]);
        }
        DB::transaction(function () use ($m) {
            $m->update(['stato' => 'confermata', 'confermata_il' => now()]);
            $this->allinea($m);
        });
        $this->avvisa($m, 'Mobilità confermata', "{$m->titolo}: {$m->dove}, {$m->periodo}.");
    }

    public function annulla(Mobilita $m): void
    {
        $avvisa = $m->valida();
        DB::transaction(function () use ($m) {
            $m->update(['stato' => 'annullata']);
            $this->allinea($m);
        });
        if ($avvisa) {
            $this->avvisa($m, 'Mobilità annullata', "{$m->titolo}: {$m->dove}, {$m->periodo}.");
        }
    }

    /** Torna in programma, per cambiare date o partecipanti. */
    public function riapri(Mobilita $m): void
    {
        DB::transaction(function () use ($m) {
            $m->update(['stato' => 'programmata', 'confermata_il' => null]);
            $this->allinea($m);
        });
    }

    /**
     * Dopo il rientro: segna chi ha partecipato e assegna le ore di scuola-lavoro.
     *
     * @param  iterable<int>  $presenti
     */
    public function concludi(Mobilita $m, iterable $presenti, User $u): int
    {
        abort_unless($m->stato === 'confermata' && $m->al <= today(), 422, 'Si conclude dopo l\'ultimo giorno di attività.');
        $presenti = collect($presenti)->map(fn ($id) => (int) $id);
        $ore = 0;
        DB::transaction(function () use ($m, $presenti, $u, &$ore) {
            foreach ($m->partecipanti as $p) {
                $p->update(['presente' => $presenti->contains($p->id)]);
                if ($p->presente && $p->alunno_id && $p->ore_fsl && modulo('fsl')) {
                    $ore += app(ScuolaLavoro::class)->aggiungi([$p->alunno_id], ['tipo' => 'riconosciuta', 'titolo' => mb_substr("Erasmus+: {$m->titolo}", 0, 150), 'ente' => $m->partner?->nome, 'dal' => $m->dal->format('Y-m-d'), 'al' => $m->al->format('Y-m-d'), 'ore' => $p->ore_fsl, 'note' => 'Mobilità internazionale'], $u)['create'];
                }
            }
            $m->update(['stato' => 'conclusa']);
        });

        return $ore;
    }

    /** Chi parte non è assente dalle lezioni; le ore dei docenti in viaggio si coprono. */
    public function allinea(Mobilita $m): void
    {
        PeriodoEstero::where('mobilita_id', $m->id)->get()->each->delete();
        AssenzaDocente::where('mobilita_id', $m->id)->get()->each->delete();
        if (! $m->valida() || $m->inArrivo() || $m->paese === 'IT') {
            return;
        }
        $m->load(['partecipanti.user.docente', 'partner']);
        foreach ($m->partecipanti as $p) {
            $periodo = ['dal' => $m->partenza, 'al' => $m->rientro, 'mobilita_id' => $m->id];
            if ($p->alunno_id) {
                PeriodoEstero::create($periodo + ['alunno_id' => $p->alunno_id, 'destinazione' => mb_substr($m->dove, 0, 120), 'scuola' => $m->partner ? mb_substr($m->partner->nome, 0, 160) : null]);
            } elseif ($p->user?->docente) {
                AssenzaDocente::create($periodo + ['docente_id' => $p->user->docente->id, 'motivo' => 'servizio']);
            }
        }
    }

    /** Studenti, famiglie e personale coinvolti. @return Collection<int, int> */
    public function utenti(Partecipante|Mobilita $di): Collection
    {
        $tutti = $di instanceof Partecipante ? collect([$di]) : $di->load(['partecipanti.alunno.genitori'])->partecipanti;

        return $tutti->flatMap(fn ($p) => [$p->user_id, $p->tutor_id, $p->alunno?->user_id, ...($p->alunno?->genitori->pluck('user_id') ?? [])])->filter()->unique()->values();
    }

    private function avvisa(Mobilita $m, string $titolo, string $testo): void
    {
        $this->notifiche->invia($this->utenti($m), 'erasmus', $titolo, $testo, route('erasmus.mie'));
    }
}
