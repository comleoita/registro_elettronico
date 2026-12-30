<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ControllaUtente;
use App\Mail\Messaggio;
use App\Models\Api\Dispositivo;
use App\Models\ChiaveDueFattori;
use App\Models\CodiceMonouso;
use App\Models\IdentitaEsterna;
use App\Models\Incarico;
use App\Models\LogAttivita;
use App\Models\PreferenzaNotifiche;
use App\Models\User;
use App\Services\Api\Dispositivi;
use App\Services\DueFattori;
use App\Services\Notifiche;
use App\Services\Posta;
use App\Services\Sessioni;
use App\Services\Sms;
use App\Services\Telegram;
use App\Support\CodiceFiscale;
use App\Support\Collegamento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Pagina personale: ogni azione riguarda solo l'utente collegato. */
class ProfiloController extends Controller
{
    public function show(Request $request, Posta $posta, Telegram $telegram, Sessioni $sessioni)
    {
        $u = $request->user();

        return view('profilo.show', [
            'u' => $u, 'incarichi' => Incarico::attivi()->where('user_id', $u->id)->with('classe')->orderBy('dal')->get(), 'preferenze' => PreferenzaNotifiche::find($u->id) ?? new PreferenzaNotifiche, 'eventi' => Notifiche::scelte($u), 'canali' => array_diff_key(Notifiche::CANALI, app(Sms::class)->attivo() ? [] : ['sms' => 1]), 'posta' => $posta->attiva(), 'telegram' => $telegram->attivo(),
            'inAttesa' => CodiceMonouso::where(['user_id' => $u->id, 'tipo' => 'email'])->whereNull('usato_il')->where('scade_il', '>', now())->value('dato'),
            'chiave' => ChiaveDueFattori::whereKey($u->id)->whereNotNull('attivo_il')->first(), 'obbligatorio' => DueFattori::obbligatorio($u),
            'google' => IdentitaEsterna::where(['user_id' => $u->id, 'fornitore' => 'google'])->first(), 'sessioni' => $sessioni->elenco($u, $request), 'dispositivi' => Dispositivo::with('applicazione')->where('user_id', $u->id)->validi()->orderByDesc('ultimo_uso')->get(),
        ]);
    }

    // --- Codice fiscale: a chi manca lo scrive chi gestisce le anagrafiche. Solo il dirigente, che non ha altri sopra di sé, indica qui il proprio.

    public function fiscale(Request $request)
    {
        return ControllaUtente::fiscaleDaIndicare($request->user()) ? view('profilo.fiscale') : redirect()->route('home');
    }

    public function salvaFiscale(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->dirigente() && ControllaUtente::fiscaleDaIndicare($u));
        $request->merge(['codice_fiscale' => CodiceFiscale::pulito(is_string($request->codice_fiscale) ? $request->codice_fiscale : null)]);
        $dati = $request->validate(['codice_fiscale' => CodiceFiscale::regole($u->docente ? 'docenti' : null, $u->docente)]);
        DB::transaction(function () use ($u, $dati) {
            $u->docente?->update($dati);
            $u->refresh()->update($dati);
            LogAttivita::scrivi('codice fiscale indicato', $u);
        });

        return redirect()->intended(route('home'))->with('ok', 'Codice fiscale salvato.');
    }

    // --- Email

    /** L'indirizzo vale solo dopo la conferma. Per cambiarlo serve la password, perché permette di reimpostarla. */
    public function email(Request $request, Posta $posta)
    {
        $u = $request->user();
        $nuova = Str::lower(trim((string) $request->input('email'))) !== Str::lower((string) $u->email);
        $dati = $request->validate(['email' => 'required|email:rfc|max:255', 'password_email' => [Rule::requiredIf($nuova), 'nullable', 'current_password']], ['password_email.required' => 'Per cambiare indirizzo indica la tua password.', 'password_email.current_password' => 'La password non è corretta.']);
        abort_unless($posta->attiva(), 422, 'L\'invio delle email non è attivo.');
        if (! RateLimiter::attempt('email|'.$u->id, 5, fn () => true, 3600)) {
            throw ValidationException::withMessages(['email' => 'Hai chiesto troppe conferme: riprova tra un\'ora.']);
        }
        $codice = CodiceMonouso::crea($u, 'email', 60 * 24, $dati['email']);
        try {
            $posta->invia($dati['email'], new Messaggio('Conferma il tuo indirizzo email', ["Conferma questo indirizzo per il nome utente {$u->username} del registro elettronico. Il collegamento vale 24 ore.", 'Se non l\'hai chiesto tu, ignora questo messaggio.'], Collegamento::verso('profilo.email.conferma', $codice), 'Conferma l\'indirizzo', 'Messaggio inviato dal registro elettronico della scuola.'));
        } catch (Throwable $e) {
            report($e);
            CodiceMonouso::where(['user_id' => $u->id, 'tipo' => 'email'])->delete();

            return back()->withErrors(['email' => 'Il messaggio non è partito: riprova più tardi.']);
        }

        return $this->fatto('Ti abbiamo inviato un messaggio: apri il collegamento per confermare l\'indirizzo.', 'profilo.show');
    }

    /** Il codice vale solo per chi l'ha chiesto e la conferma richiede un clic: i controlli automatici della posta aprono i collegamenti. */
    private function codiceEmail(Request $request, string $codice): ?CodiceMonouso
    {
        $c = CodiceMonouso::trova('email', $codice);

        return $c?->user_id === $request->user()->id ? $c : null;
    }

    public function confermaEmail(Request $request, string $codice)
    {
        $c = $this->codiceEmail($request, $codice);

        return $c ? view('profilo.email', ['codice' => $codice, 'email' => $c->dato]) : redirect()->route('profilo.show')->withErrors('Il collegamento non è valido, è scaduto o riguarda un\'altra utenza.');
    }

    public function salvaEmail(Request $request, string $codice, Posta $posta)
    {
        $c = $this->codiceEmail($request, $codice);
        if (! $c?->consuma()) {
            return redirect()->route('profilo.show')->withErrors('Il collegamento non è valido o è scaduto.');
        }
        $u = $request->user();
        $vecchia = $u->email_verificata_il ? $u->email : null;
        $u->update(['email' => $c->dato, 'email_verificata_il' => now()]);
        CodiceMonouso::where(['user_id' => $u->id, 'tipo' => 'password'])->delete();
        if ($vecchia && Str::lower($vecchia) !== Str::lower($c->dato)) {
            rescue(fn () => $posta->invia($vecchia, new Messaggio('Il tuo indirizzo email è cambiato', ["Il nome utente {$u->username} del registro ora usa un altro indirizzo. Se non sei stato tu, avvisa subito la segreteria."], motivo: 'Gli avvisi di sicurezza si inviano sempre.')));
        }

        return $this->fatto('Indirizzo confermato. Ora puoi scegliere quali avvisi ricevere.', 'profilo.show');
    }

    // --- Avvisi

    public function notifiche(Request $request)
    {
        $u = $request->user();
        $ammessi = Rule::in(array_keys(Notifiche::scelte($u)));
        $dati = $request->validate(['email' => 'nullable|array', 'email.*' => $ammessi, 'telegram' => 'nullable|array', 'telegram.*' => $ammessi, 'sms' => 'nullable|array', 'sms.*' => Rule::in(Sms::eventi())]);
        PreferenzaNotifiche::updateOrCreate(['user_id' => $u->id], ['email' => array_values($dati['email'] ?? []), 'telegram' => array_values($dati['telegram'] ?? [])] + (app(Sms::class)->attivo() ? ['sms' => array_values($dati['sms'] ?? [])] : []));

        return $this->fatto('Scelta degli avvisi salvata.', 'profilo.show');
    }

    public function collegaTelegram(Request $request, Telegram $telegram)
    {
        abort_unless($telegram->attivo(), 422, 'Telegram non è attivo.');

        return redirect()->route('profilo.show')->with('telegram', CodiceMonouso::crea($request->user(), 'telegram', 15));
    }

    public function scollegaTelegram(Request $request)
    {
        PreferenzaNotifiche::whereKey($request->user()->id)->update(['telegram_chat' => null]);

        return $this->fatto('Telegram scollegato.', 'profilo.show');
    }

    // --- Codice temporaneo

    public function codice(Request $request, DueFattori $dueFattori)
    {
        $u = $request->user();
        if ($dueFattori->attivo($u)) {
            return redirect()->route('profilo.show');
        }
        $chiave = $dueFattori->prepara($u);

        return view('profilo.codice', ['qr' => $dueFattori->qr($chiave, $u), 'segreto' => trim(chunk_split($chiave->segreto, 4, ' ')), 'obbligatorio' => DueFattori::obbligatorio($u)]);
    }

    public function attivaCodice(Request $request, DueFattori $dueFattori, Sessioni $sessioni, Notifiche $notifiche)
    {
        $u = $request->user();
        $codici = $dueFattori->attiva($u, $request->validate(['codice' => 'required|string|max:20'])['codice']);
        if (! $codici) {
            throw ValidationException::withMessages(['codice' => 'Codice non corretto: controlla che l\'ora del telefono sia esatta e riprova.']);
        }
        // Le sessioni aperte senza codice non valgono più.
        $sessioni->chiudiTutte($u, $request->session()->getId());
        app(Dispositivi::class)->revocaUtente($u, 'Attivato il codice temporaneo.');
        LogAttivita::scrivi('sicurezza', $u, ['evento' => 'codice temporaneo attivato']);
        $notifiche->invia([$u], 'accesso', 'Codice temporaneo attivato', 'Dal prossimo accesso servirà anche il codice dell\'app.', route('profilo.show'));

        return redirect()->route('profilo.codice.recupero')->with('recupero', $codici);
    }

    /** I codici di recupero si vedono una volta sola, subito dopo la creazione. */
    public function recupero(Request $request)
    {
        return ($codici = $request->session()->get('recupero')) ? view('profilo.recupero', ['codici' => $codici]) : redirect()->route('profilo.show');
    }

    private function conPassword(Request $request): void
    {
        $request->validate(['password_codice' => 'required|current_password'], ['password_codice.required' => 'Indica la tua password.', 'password_codice.current_password' => 'La password non è corretta.']);
    }

    public function nuoviRecuperi(Request $request, DueFattori $dueFattori)
    {
        $this->conPassword($request);
        abort_unless($dueFattori->attivo($request->user()), 422);
        LogAttivita::scrivi('sicurezza', $request->user(), ['evento' => 'nuovi codici di recupero']);

        return redirect()->route('profilo.codice.recupero')->with('recupero', $dueFattori->nuoviRecuperi($request->user()));
    }

    public function disattivaCodice(Request $request, DueFattori $dueFattori, Notifiche $notifiche)
    {
        $this->conPassword($request);
        $u = $request->user();
        $dueFattori->azzera($u);
        LogAttivita::scrivi('sicurezza', $u, ['evento' => 'codice temporaneo disattivato']);
        $notifiche->invia([$u], 'accesso', 'Codice temporaneo disattivato', '', route('profilo.show'));

        return $this->fatto('Codice temporaneo disattivato.', 'profilo.show');
    }

    // --- Account collegati e sessioni

    public function scollegaGoogle(Request $request)
    {
        IdentitaEsterna::where(['user_id' => $request->user()->id, 'fornitore' => 'google'])->delete();
        LogAttivita::scrivi('sicurezza', $request->user(), ['evento' => 'account Google scollegato']);

        return $this->fatto('Account Google scollegato. Al prossimo accesso con Google sarà associato di nuovo in base all\'email.', 'profilo.show');
    }

    public function chiudiSessione(Request $request, string $sessione, Sessioni $sessioni)
    {
        $chiusa = $sessioni->chiudi($request->user(), $sessione);

        return $chiusa ? $this->fatto('Sessione chiusa.', 'profilo.show') : redirect()->route('profilo.show')->withErrors('La sessione era già chiusa.');
    }

    public function chiudiSessioni(Request $request, Sessioni $sessioni)
    {
        $sessioni->chiudiTutte($request->user(), $request->session()->getId());

        return $this->fatto('Altre sessioni chiuse.', 'profilo.show');
    }

    public function scollegaApp(Request $request, Dispositivo $dispositivo, Dispositivi $dispositivi)
    {
        $this->consenti($dispositivo->user_id === $request->user()->id);
        if ($dispositivo->valido()) {
            $dispositivi->revoca($dispositivo, 'Scollegato dalla persona.');
        }

        return $this->fatto('Dispositivo scollegato.', 'profilo.show');
    }

    // --- Dirigenza

    /** Telefono perso: la dirigenza toglie codice temporaneo e account collegati, e l'operazione resta nel registro delle attività. */
    public function azzera(Request $request, User $utente, DueFattori $dueFattori, Sessioni $sessioni, Notifiche $notifiche)
    {
        $io = $request->user();
        $this->consenti($io->dirigenza() && ($io->dirigente() || ! $utente->dirigenza()));
        abort_if($utente->is($io), 422, 'Per la tua utenza usa il profilo.');
        $dueFattori->azzera($utente);
        IdentitaEsterna::where('user_id', $utente->id)->delete();
        $sessioni->chiudiTutte($utente);
        app(Dispositivi::class)->revocaUtente($utente, 'Accessi azzerati dalla dirigenza.');
        LogAttivita::scrivi('sicurezza', $utente, ['evento' => 'codice temporaneo e account collegati azzerati dalla dirigenza']);
        $notifiche->invia([$utente], 'accesso', 'La dirigenza ha azzerato il tuo codice temporaneo', 'Puoi attivarlo di nuovo dal profilo.', route('profilo.show'));

        return $this->fatto("Codice temporaneo e account collegati di {$utente->nominativo} azzerati.");
    }
}
