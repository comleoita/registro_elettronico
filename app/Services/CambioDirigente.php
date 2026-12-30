<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\User;
use App\Support\CodiceFiscale;
use App\Support\Dirigenti;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Arrivo di un nuovo dirigente scolastico. Lo registra anche la segreteria, perché chi lascia la scuola può non essere più raggiungibile.
 * Chi c'era prima resta attivo fino al primo accesso del nuovo; dirigenza e segreteria sono avvisate subito e possono annullare.
 */
class CambioDirigente
{
    private const CHIAVE = 'cambio_dirigente';

    public function __construct(private Credenziali $credenziali, private Notifiche $notifiche) {}

    /** @return ?array{nuovo: User, autore: ?User, il: string, atto: string} */
    public function inCorso(): ?array
    {
        $d = json_decode((string) impostazione(self::CHIAVE), true);
        $u = $d ? User::where('attivo', true)->find($d['nuovo']) : null;

        return $u ? ['nuovo' => $u, 'autore' => User::find($d['autore']), 'il' => $d['il'], 'atto' => $d['atto']] : null;
    }

    /** @return array{0: User, 1: string} utenza e password provvisoria */
    public function registra(User $chi, array $dati): array
    {
        if ($this->inCorso()) {
            throw ValidationException::withMessages(['cognome' => 'È già registrato un nuovo dirigente che non è ancora entrato: annullalo prima di indicarne un altro.']);
        }
        if (User::where(['ruolo' => Ruolo::Dirigente, 'attivo' => true])->whereRaw('upper(codice_fiscale) = ?', [$dati['codice_fiscale']])->exists()) {
            throw ValidationException::withMessages(['codice_fiscale' => 'Questa persona è già il dirigente scolastico.']);
        }
        SchedePersone::controllaPersona($chi, $dati['codice_fiscale'], $dati['cognome'], $dati['nome']);
        $atto = $dati['atto'];
        unset($dati['atto']);
        $password = $this->credenziali->temporanea();
        $nuovo = DB::transaction(function () use ($chi, $dati, $atto, $password) {
            $u = User::create($dati + ['username' => $this->credenziali->username($dati['cognome'], $dati['nome']), 'ruolo' => Ruolo::Dirigente, 'password' => $password, 'cambio_password' => true]);
            Impostazione::scrivi(self::CHIAVE, json_encode(['nuovo' => $u->id, 'autore' => $chi->id, 'il' => now()->format('d/m/Y H:i'), 'atto' => $atto]));
            LogAttivita::scrivi('nuovo dirigente registrato', $u, ['atto' => $atto]);

            return $u;
        });
        $this->avvisa($chi, 'È stato registrato un nuovo dirigente scolastico', "{$chi->nominativo} ha registrato {$nuovo->nominativo} ({$atto}). Al suo primo accesso l'utenza del dirigente precedente si disattiva. Se non è corretto, annulla subito.", $nuovo);

        return [$nuovo, $password];
    }

    public function annulla(User $chi): void
    {
        $c = $this->inCorso();
        abort_unless($c !== null, 422, 'Non c\'è nessun cambio da annullare.');
        DB::transaction(function () use ($c) {
            $c['nuovo']->update(['attivo' => false]);
            Impostazione::scrivi(self::CHIAVE, null);
            LogAttivita::scrivi('nuovo dirigente annullato', $c['nuovo']);
        });
        $this->avvisa($chi, 'Cambio del dirigente annullato', "{$chi->nominativo} ha annullato la registrazione di {$c['nuovo']->nominativo}.", $c['nuovo']);
    }

    /** Al primo accesso del nuovo dirigente finisce il servizio di chi c'era prima. */
    public function entrato(User $u): void
    {
        if (! $u->dirigente() || ! ($c = $this->inCorso()) || ! $c['nuovo']->is($u)) {
            return;
        }
        $prima = User::where(['ruolo' => Ruolo::Dirigente, 'attivo' => true])->whereKeyNot($u->id)->get();
        DB::transaction(function () use ($prima, $u) {
            foreach ($prima as $p) {
                $p->update(['attivo' => false]);
                LogAttivita::scrivi('dirigente uscente disattivato', $p);
            }
            Impostazione::scrivi(self::CHIAVE, null);
            // Da ora i documenti portano il suo nome; quelli già fatti restano a nome di chi c'era.
            $attuale = mb_strtolower((string) impostazione('istituto_dirigente'));
            if (! str_contains($attuale, mb_strtolower($u->cognome)) || ! str_contains($attuale, mb_strtolower($u->nome))) {
                Dirigenti::cambia("{$u->nome} {$u->cognome}", now());
            }
        });
        $this->avvisa($u, 'Il nuovo dirigente scolastico è in servizio', $u->nominativo.' è entrato nel registro.'.($prima->isEmpty() ? '' : ' Disattivata l\'utenza di '.$prima->pluck('nominativo')->join(', ').'.'), $u);
    }

    private function avvisa(User $chi, string $titolo, string $testo, User $nuovo): void
    {
        $this->notifiche->invia(User::whereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente, ...Ruolo::UFFICIO])->where('attivo', true)->whereKeyNot([$chi->id, $nuovo->id])->get(), 'accesso', $titolo, $testo, route('utenti.dirigente'));
    }

    /** Regole del modulo. */
    public static function regole(): array
    {
        return ['cognome' => 'required|string|max:80', 'nome' => 'required|string|max:80', 'codice_fiscale' => CodiceFiscale::regole(), 'email' => 'nullable|email|max:255', 'atto' => 'required|string|max:160'];
    }
}
