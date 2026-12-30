<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ControllaUtente;
use App\Jobs\InviaRecuperoPassword;
use App\Models\CodiceMonouso;
use App\Models\LogAttivita;
use App\Models\User;
use App\Services\Accesso;
use App\Services\Cns;
use App\Services\DueFattori;
use App\Services\IdentitaPropria;
use App\Services\MetodiAccesso;
use App\Services\Notifiche;
use App\Services\OpenId;
use App\Services\Sessioni;
use App\Support\Collegamento;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AccessoController extends Controller
{
    public const TENTATIVI = 5;

    public static function regolePassword(): Password
    {
        return Password::min(10)->mixedCase()->numbers();
    }

    public function form()
    {
        return view('accesso.login');
    }

    public function login(Request $request, Accesso $accesso)
    {
        $dati = $request->validate(['username' => 'required|string|max:255', 'password' => 'required|string|max:200']);
        $chi = Str::lower(trim($dati['username']));
        $chiave = $chi.'|'.$request->ip();
        // Prima si conta e poi si controlla: molte richieste insieme non superano il limite.
        if (RateLimiter::hit($chiave, 120) > self::TENTATIVI) {
            throw ValidationException::withMessages(['username' => 'Troppi tentativi: riprova tra '.RateLimiter::availableIn($chiave).' secondi.']);
        }
        $utenti = $this->riconosciuti($chi, $dati['password']);
        if ($utenti->isEmpty()) {
            LogAttivita::scrivi('login fallito', null, ['username' => $dati['username']]);
            throw ValidationException::withMessages(['username' => 'Dati di accesso non corretti.']);
        }
        RateLimiter::clear($chiave);
        // Un'utenza disattivata non impedisce di entrare con le altre della stessa persona.
        $aperte = $utenti->count() > 1 ? $utenti->reject(fn ($u) => ControllaUtente::bloccato($u))->values() : $utenti;
        if ($aperte->count() > 1) {
            $accesso->proponi($request, $aperte, 'password');

            return redirect()->route('accesso.scelta');
        }

        return $accesso->identificato($request, $aperte->first() ?? $utenti->first(), 'password');
    }

    /** Utenze con quel nome utente, email o codice fiscale e con quella password. Un'email di famiglia può valere per più persone. */
    private function riconosciuti(string $chi, string $password): Collection
    {
        $utenti = User::whereRaw('lower(username) = ?', [$chi])->orWhereRaw('lower(email) = ?', [$chi])->orWhereRaw('lower(codice_fiscale) = ?', [$chi])->orderBy('id')->limit(10)->get()
            // Confronto esatto con qualunque database: a ogni persona corrisponde un solo modo di scrivere il nome, quindi un solo conteggio dei tentativi.
            ->filter(fn ($u) => in_array($chi, array_map(fn ($v) => Str::lower((string) $v), [$u->username, $u->email, $u->codice_fiscale]), true))->values();
        if ($utenti->isEmpty()) {
            // Stesso tempo di risposta anche se l'utenza non esiste.
            Hash::check($password, self::finta());
        }

        return $utenti->filter(fn ($u) => Hash::check($password, $u->password))->values();
    }

    private static function finta(): string
    {
        return Cache::rememberForever('accesso.finta', fn () => Hash::make(Str::random(40)));
    }

    // --- Più profili della stessa persona

    public function profili(Request $request)
    {
        $utenti = $request->user()->altriProfili();
        abort_if($utenti->isEmpty(), 404);

        return view('accesso.profili', ['utenti' => $utenti]);
    }

    public function cambiaProfilo(Request $request, Accesso $accesso)
    {
        $dati = $request->validate(['utente' => 'required|integer', 'password' => 'required|string|max:200']);
        $altro = $request->user()->altriProfili()->firstWhere('id', (int) $dati['utente']);
        $this->consenti($altro !== null);
        $chiave = 'profilo|'.$altro->id;
        if (RateLimiter::tooManyAttempts($chiave, self::TENTATIVI)) {
            throw ValidationException::withMessages(['password' => 'Troppi tentativi: riprova più tardi.']);
        }
        if (! Hash::check($dati['password'], $altro->password)) {
            RateLimiter::hit($chiave, 300);
            LogAttivita::scrivi('login fallito', $altro, ['motivo' => 'cambio di profilo']);
            throw ValidationException::withMessages(['password' => 'Password non corretta.']);
        }
        RateLimiter::clear($chiave);
        LogAttivita::scrivi('logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();

        return $accesso->identificato($request, $altro, 'password');
    }

    // --- Codice temporaneo

    public function codice(Request $request, Accesso $accesso)
    {
        return $accesso->inAttesa($request) ? view('accesso.codice') : redirect()->route('login');
    }

    public function verificaCodice(Request $request, Accesso $accesso, DueFattori $dueFattori)
    {
        $u = $accesso->inAttesa($request);
        if (! $u) {
            return redirect()->route('login')->withErrors(['username' => 'Il tempo per inserire il codice è scaduto: accedi di nuovo.']);
        }
        $codice = $request->validate(['codice' => 'required|string|max:30'])['codice'];
        // Il limite è per utente, da qualunque indirizzo: chi arriva qui conosce già la password.
        $chiave = 'codice|'.$u->id;
        // Prima si conta e poi si controlla: molte richieste insieme non superano il limite.
        if (RateLimiter::hit($chiave, 900) > self::TENTATIVI) {
            $accesso->dimentica($request);

            return redirect()->route('login')->withErrors(['username' => 'Troppi codici errati: riprova tra '.ceil(RateLimiter::availableIn($chiave) / 60).' minuti.']);
        }
        if (! $dueFattori->verifica($u, $codice)) {
            LogAttivita::scrivi('login fallito', $u, ['motivo' => 'codice temporaneo errato'], $u->id);
            throw ValidationException::withMessages(['codice' => 'Codice non corretto o già usato.']);
        }
        RateLimiter::clear($chiave);

        return $accesso->completa($request, $u);
    }

    // --- Google, SPID, CIE e CNS

    private static function propria(string $fornitore): bool
    {
        return in_array($fornitore, ['spid', 'cie'], true) && impostazione('spid_modo') === 'propria';
    }

    public function esterno(Request $request, string $fornitore, MetodiAccesso $metodi, OpenId $openId, IdentitaPropria $propria, Cns $cns)
    {
        abort_unless($metodi->attivo($fornitore), 404);
        try {
            return redirect()->away(match (true) {
                $fornitore === 'cns' => $cns->avvia($request),
                self::propria($fornitore) => $propria->avvia($fornitore, $request),
                // Il gateway del Ministero è uno solo e lì si sceglie fra SPID e CIE.
                default => $openId->indirizzo($fornitore === 'cie' ? 'spid' : $fornitore, $request),
            });
        } catch (RuntimeException $e) {
            return $this->rifiuta($fornitore, $e->getMessage());
        }
    }

    /** Risposta firmata della libreria SPID e CIE installata a scuola: si controlla al passo successivo, nella sessione di partenza. */
    public function identita(Request $request, string $fornitore, MetodiAccesso $metodi, IdentitaPropria $propria)
    {
        abort_unless(self::propria($fornitore) && $metodi->attivo($fornitore), 404);

        return redirect()->away($propria->ricevi($fornitore, $request), 303);
    }

    /** Sull'indirizzo che chiede il certificato della carta. */
    public function carta(Request $request, Cns $cns)
    {
        abort_unless($cns->attiva(), 404);
        try {
            return redirect()->away($cns->carta($request));
        } catch (RuntimeException $e) {
            LogAttivita::scrivi('login fallito', null, ['con' => 'cns', 'motivo' => $e->getMessage()]);

            return redirect()->away(Collegamento::verso('login', ['cns' => [Cns::REVOCATA => 'revocata', Cns::NON_CONTROLLATA => 'controllo'][$e->getCode()] ?? 'errore']));
        }
    }

    public function ritorno(Request $request, string $fornitore, MetodiAccesso $metodi, OpenId $openId, IdentitaPropria $propria, Cns $cns, Accesso $accesso)
    {
        abort_unless($metodi->attivo($fornitore), 404);
        try {
            $utenti = match (true) {
                $fornitore === 'cns' => $openId->perCodiceFiscale($cns->ritorno($request)),
                self::propria($fornitore) => $openId->perCodiceFiscale($propria->codiceFiscale($fornitore, $request)),
                default => $openId->utenti($fornitore, $openId->identita($fornitore, $request)),
            };
        } catch (RuntimeException $e) {
            return $this->rifiuta($fornitore, $e->getMessage());
        }

        if ($utenti->count() > 1) {
            $accesso->proponi($request, $utenti, $fornitore);

            return redirect()->route('accesso.scelta');
        }

        return $utenti->isEmpty() ? $this->rifiuta($fornitore, 'nessuna corrispondenza', OpenId::NON_TROVATO) : $accesso->identificato($request, $utenti->first(), $fornitore);
    }

    /** Stesso codice fiscale su più utenze, per esempio docente e genitore. */
    public function scelta(Request $request, Accesso $accesso)
    {
        $utenti = $accesso->proposti($request);

        return $utenti->isEmpty() ? redirect()->route('login') : view('accesso.scelta', ['utenti' => $utenti]);
    }

    public function scegli(Request $request, Accesso $accesso)
    {
        $u = $accesso->proposti($request)->firstWhere('id', $request->integer('utente'));
        if (! $u) {
            return redirect()->route('login')->withErrors(['username' => 'Il tempo per scegliere è scaduto: accedi di nuovo.']);
        }

        return $accesso->identificato($request, $u, $request->session()->pull('accesso.proposte')['metodo']);
    }

    private function rifiuta(string $fornitore, string $motivo, string $messaggio = 'Accesso non riuscito: riprova o usa il nome utente.')
    {
        LogAttivita::scrivi('login fallito', null, ['con' => $fornitore, 'motivo' => $motivo]);

        return redirect()->route('login')->withErrors(['username' => $messaggio]);
    }

    public function logout(Request $request)
    {
        LogAttivita::scrivi('logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    // --- Password

    public function modificaPassword()
    {
        return view('accesso.password');
    }

    public function aggiornaPassword(Request $request, Sessioni $sessioni, Notifiche $notifiche)
    {
        $dati = $request->validate([
            'attuale' => 'required|current_password',
            'password' => ['required', 'confirmed', 'different:attuale', self::regolePassword()],
        ]);
        $u = $request->user();
        $u->update(['password' => $dati['password'], 'cambio_password' => false, 'remember_token' => Str::random(60)]);
        CodiceMonouso::where(['user_id' => $u->id, 'tipo' => 'password'])->delete();
        $request->session()->regenerate();
        Accesso::fissaVersione($request, $u);
        $sessioni->chiudiTutte($u, $request->session()->getId());
        $notifiche->invia([$u], 'accesso', 'La tua password è stata cambiata', 'Le altre sessioni aperte sono state chiuse.', route('profilo.show'));

        return redirect()->intended(route('home'))->with('ok', 'Password aggiornata.');
    }

    // --- Password dimenticata

    public function dimenticata()
    {
        return view('accesso.dimenticata');
    }

    public function richiediPassword(Request $request)
    {
        $chi = Str::lower(trim($request->validate(['chi' => 'required|string|max:255'], [], ['chi' => 'nome utente o email'])['chi']));
        $daQui = 'recupero|'.$request->ip();
        if (RateLimiter::tooManyAttempts($daQui, 20)) {
            throw ValidationException::withMessages(['chi' => 'Troppe richieste: riprova più tardi.']);
        }
        RateLimiter::hit($daQui, 3600);
        // Oltre il limite per persona la richiesta si ignora senza dirlo, per non dare indizi.
        if (RateLimiter::attempt('recupero|'.sha1($chi), 3, fn () => true, 3600)) {
            rescue(fn () => InviaRecuperoPassword::dispatch($chi));
        }

        return $this->fatto('Se i dati corrispondono a un\'utenza con un\'email confermata, entro pochi minuti riceverai un messaggio con le istruzioni.', 'recupero.form');
    }

    public function nuovaPassword(string $codice)
    {
        return CodiceMonouso::trova('password', $codice) ? view('accesso.nuova', ['codice' => $codice]) : $this->codiceScaduto();
    }

    private function codiceScaduto()
    {
        return redirect()->route('recupero.form')->withErrors(['chi' => 'Il collegamento non è valido o è scaduto: chiedine uno nuovo.']);
    }

    public function salvaNuovaPassword(Request $request, Sessioni $sessioni, Notifiche $notifiche)
    {
        $dati = $request->validate(['codice' => 'required|string|max:100', 'password' => ['required', 'confirmed', self::regolePassword()]]);
        $codice = CodiceMonouso::trova('password', $dati['codice']);
        if (! $codice?->user->attivo) {
            return $this->codiceScaduto();
        }
        $u = $codice->user;
        $fatto = DB::transaction(function () use ($codice, $u, $dati) {
            return $codice->consuma() && $u->update(['password' => $dati['password'], 'cambio_password' => false, 'remember_token' => Str::random(60)]);
        });
        if (! $fatto) {
            return $this->codiceScaduto();
        }
        $sessioni->chiudiTutte($u);
        LogAttivita::scrivi('sicurezza', $u, ['evento' => 'password reimpostata con il collegamento via email'], $u->id);
        $notifiche->invia([$u], 'accesso', 'La tua password è stata cambiata', 'Le sessioni aperte sono state chiuse.', route('profilo.show'));

        // Nessun accesso automatico: chi usa il codice temporaneo deve indicarlo anche ora.
        return $this->fatto('Password aggiornata: ora puoi accedere.', 'login');
    }
}
