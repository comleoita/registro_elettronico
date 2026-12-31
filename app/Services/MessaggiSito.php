<?php

namespace App\Services;

use App\Jobs\InviaContatto;
use App\Models\Avviso;
use App\Models\LogAttivita;
use App\Models\Sito\Contatto;
use App\Models\Sito\MessaggioContatto;
use App\Models\User;

/** Messaggi dei moduli di contatto: avviso nel registro ed email a chi li riceve. */
class MessaggiSito
{
    public function __construct(private Notifiche $notifiche, private Posta $posta) {}

    public function ricevi(Contatto $c, array $dati): void
    {
        // Doppio clic o pagina ricaricata: lo stesso messaggio non arriva due volte.
        if ($c->messaggi()->where('email', $dati['email'])->where('testo', $dati['testo'])->where('created_at', '>', now()->subHour())->exists()) {
            return;
        }
        $m = $c->messaggi()->create($dati);
        $a = $c->riceventi();
        $this->notifiche->invia($a, 'contatto', "Messaggio dal sito: {$c->titolo}", "Da {$m->nome}.", $m->percorso());
        if ($this->posta->attiva()) {
            foreach ($a->filter(fn (User $u) => filled($u->email)) as $u) {
                rescue(fn () => InviaContatto::dispatch($m->id, $u->id));
            }
        }
    }

    /** Quando qualcuno se ne occupa, l'avviso non resta da leggere agli altri. */
    public function gestito(MessaggioContatto $m, ?User $da): void
    {
        $m->update(['gestito_il' => $da ? now() : null, 'gestito_da' => $da?->id]);
        if ($da) {
            Avviso::where('evento', 'contatto')->where('url', $m->percorso())->whereNull('letto_il')->update(['letto_il' => now()]);
        }
    }

    public function elimina(MessaggioContatto $m): void
    {
        Avviso::where('evento', 'contatto')->where('url', $m->percorso())->delete();
        LogAttivita::scrivi('eliminazione', null, ['messaggio dal sito' => $m->id, 'modulo' => $m->contatto->titolo]);
        $m->delete();
    }

    public function eliminaModulo(Contatto $c): void
    {
        $c->messaggi()->with('contatto')->get()->each($this->elimina(...));
        $c->delete();
    }

    /** Toglie i messaggi più vecchi dei mesi scelti. */
    public function pulisci(): int
    {
        $n = 0;
        foreach (Contatto::all() as $c) {
            $c->messaggi()->with('contatto')->where('created_at', '<', now()->subMonths($c->conserva_mesi))->get()->each(function ($m) use (&$n) {
                $this->elimina($m);
                $n++;
            });
        }

        return $n;
    }
}
