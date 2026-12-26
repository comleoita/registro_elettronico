<?php

namespace App\Http\Controllers;

use App\Enums\Ruolo;
use App\Mail\Messaggio;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\PreferenzaNotifiche;
use App\Models\Sso\Applicazione;
use App\Services\AvvisiAgenda;
use App\Services\DueFattori;
use App\Services\OpenId;
use App\Services\Posta;
use App\Services\Telegram;
use App\Support\Collegamento;
use App\Support\Segreti;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/** Impostazioni di avvisi e accessi, riservate alla dirigenza. I segreti si possono sostituire ma non rileggere. */
class ServiziController extends Controller
{
    // --- Avvisi

    public function notifiche(Posta $posta, Telegram $telegram)
    {
        $ultima = Cache::get('notifiche_ultima_esecuzione');
        $ultima = $ultima ? Carbon::parse($ultima) : null;

        return view('impostazioni.notifiche', [
            'posta' => $posta->attiva(), 'telegram' => $telegram->attivo(), 'ultima' => $ultima, 'ferma' => ! $ultima || $ultima->lt(now()->subMinutes(10)),
            'ritardo' => AvvisiAgenda::RITARDO, 'https' => str_starts_with((string) config('app.url'), 'https://'),
            'collegato' => PreferenzaNotifiche::whereKey(auth()->id())->whereNotNull('telegram_chat')->exists(),
        ]);
    }

    public function salvaOrari(Request $request)
    {
        $dati = $request->validate(['ora' => 'required|date_format:H:i', 'ritardo' => 'required|integer|between:0,1440']);
        Impostazione::scrivi('notifiche_ora_riepilogo', $dati['ora']);
        Impostazione::scrivi('notifiche_ritardo_agenda', (string) $dati['ritardo']);

        return $this->salvate('orari degli avvisi');
    }

    /** Se cambia il server serve di nuovo la password: altrimenti quella salvata finirebbe a un server scelto da altri. */
    private function segretoRichiesto(Request $request, string $campo, string $chiave, bool $cambiato): void
    {
        if (! $request->input($campo) && $cambiato && Segreti::leggi($chiave)) {
            throw ValidationException::withMessages([$campo => 'Hai cambiato destinazione: inserisci di nuovo la chiave o la password.']);
        }
    }

    public function salvaPosta(Request $request)
    {
        if ($request->boolean('spegni')) {
            foreach (['posta_host', 'posta_porta', 'posta_protezione', 'posta_utente', 'posta_mittente', 'posta_password'] as $c) {
                Impostazione::scrivi($c, null);
            }

            return $this->salvate('email rimossa');
        }
        $dati = $request->validate([
            'posta_host' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9.-]+$/'], 'posta_porta' => 'required|integer|between:1,65535', 'posta_protezione' => ['required', Rule::in(array_keys(Posta::PROTEZIONI))],
            'posta_utente' => 'nullable|string|max:200', 'posta_mittente' => 'required|email|max:200', 'posta_password' => 'nullable|string|max:500',
        ], ['posta_host.regex' => 'Indica solo il nome del server, per esempio smtp.scuola.it.']);
        $this->segretoRichiesto($request, 'posta_password', 'posta_password', $dati['posta_host'] !== impostazione('posta_host') || $dati['posta_protezione'] !== impostazione('posta_protezione') || (string) $dati['posta_porta'] !== impostazione('posta_porta'));
        foreach (['posta_host', 'posta_porta', 'posta_protezione', 'posta_utente', 'posta_mittente'] as $c) {
            Impostazione::scrivi($c, isset($dati[$c]) ? (string) $dati[$c] : null);
        }
        if ($dati['posta_password'] ?? null) {
            Segreti::scrivi('posta_password', $dati['posta_password']);
        }

        return $this->salvate('email');
    }

    public function provaPosta(Request $request, Posta $posta)
    {
        $a = $request->validate(['destinatario' => 'required|email|max:200'])['destinatario'];
        abort_unless($posta->attiva(), 422, 'Prima configura l\'invio delle email.');
        try {
            $posta->invia($a, new Messaggio('Messaggio di prova', ['L\'invio delle email dal registro elettronico funziona.'], Collegamento::verso('home'), motivo: 'Messaggio di prova chiesto dalla dirigenza.'));
        } catch (Throwable $e) {
            return back()->withErrors(['destinatario' => 'Invio non riuscito: '.Str::limit(strip_tags($e->getMessage()), 250)]);
        }

        return $this->fatto("Messaggio di prova inviato a $a.");
    }

    public function salvaTelegram(Request $request, Telegram $telegram)
    {
        if ($request->boolean('spegni')) {
            rescue(fn () => $telegram->chiama('deleteWebhook'), report: false);
            foreach (['telegram_token', 'telegram_segreto', 'telegram_bot', 'telegram_modo', 'telegram_offset'] as $c) {
                Impostazione::scrivi($c, null);
            }

            return $this->salvate('Telegram rimosso');
        }
        $dati = $request->validate(['telegram_token' => ['nullable', 'regex:'.Telegram::FORMATO_TOKEN], 'telegram_modo' => ['required', Rule::in(array_keys(Telegram::MODI))]], ['telegram_token.regex' => 'Il token non ha il formato previsto: copialo di nuovo da BotFather.']);
        $token = ($dati['telegram_token'] ?? null) ?: Segreti::leggi('telegram_token');
        if (! $token) {
            throw ValidationException::withMessages(['telegram_token' => 'Inserisci il token ricevuto da BotFather.']);
        }
        if ($dati['telegram_modo'] === 'webhook' && ! str_starts_with((string) config('app.url'), 'https://')) {
            throw ValidationException::withMessages(['telegram_modo' => 'La ricezione immediata richiede che APP_URL sia un indirizzo HTTPS raggiungibile da Internet.']);
        }
        try {
            $bot = $telegram->configura($token, $dati['telegram_modo']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['telegram_token' => $e->getMessage()]);
        }
        if ($bot !== impostazione('telegram_bot')) {
            Impostazione::scrivi('telegram_offset', null);
        }
        Segreti::scrivi('telegram_token', $token);
        Impostazione::scrivi('telegram_bot', $bot);
        Impostazione::scrivi('telegram_modo', $dati['telegram_modo']);

        return $this->salvate("bot Telegram @$bot");
    }

    public function provaTelegram(Request $request, Telegram $telegram)
    {
        $chat = PreferenzaNotifiche::find($request->user()->id)?->telegram_chat;
        if (! $chat) {
            return back()->withErrors('Prima collega il tuo Telegram dal profilo.');
        }
        try {
            $telegram->manda($chat, 'Messaggio di prova dal registro elettronico.');
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto('Messaggio di prova inviato al tuo Telegram.');
    }

    /** Messaggi del bot in arrivo da Telegram: si accettano solo con il segreto concordato. */
    public function webhook(Request $request, Telegram $telegram)
    {
        $segreto = Segreti::leggi('telegram_segreto');
        if (! $segreto || ! hash_equals($segreto, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            return response()->noContent(403); // Senza sessione la pagina di errore non si può comporre.
        }
        rescue(fn () => $telegram->ricevi($request->json()->all()));

        return response()->noContent(200);
    }

    // --- Accessi

    public function accessi(OpenId $openId)
    {
        return view('impostazioni.accessi', [
            'ruoli' => collect(Ruolo::cases())->mapWithKeys(fn ($r) => [$r->value => $r->etichetta()]), 'obbligatori' => DueFattori::ruoli(),
            'google' => $openId->attivo('google'), 'spid' => $openId->attivo('spid'), 'emittente' => $openId->emittente('spid'),
            'stessoIndirizzo' => rtrim((string) config('app.url'), '/') === url('/'),
        ]);
    }

    public function salvaCodice(Request $request)
    {
        $dati = $request->validate(['ruoli' => 'nullable|array', 'ruoli.*' => Rule::enum(Ruolo::class)]);
        Impostazione::scrivi('due_fattori_ruoli', implode(',', $dati['ruoli'] ?? []));
        Impostazione::scrivi('due_fattori_non_con_spid', $request->boolean('non_con_spid') ? '1' : '0');

        return $this->salvate('codice temporaneo');
    }

    public function salvaFornitore(Request $request, string $fornitore, OpenId $openId)
    {
        // I due moduli stanno nella stessa pagina: ogni campo porta il nome del fornitore.
        [$client, $segreto, $domini, $emittente] = ["{$fornitore}_client", "{$fornitore}_segreto", 'google_domini', 'spid_emittente'];
        $attivo = $request->boolean("{$fornitore}_attivo");
        $dati = $request->validate([
            $client => [Rule::requiredIf($attivo), 'nullable', 'string', 'max:255'], $segreto => 'nullable|string|max:500',
            $domini => [Rule::excludeIf($fornitore !== 'google'), Rule::requiredIf($attivo), 'nullable', 'string', 'max:500', 'regex:/^\s*[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+(\s*,\s*[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+)*\s*$/'],
            $emittente => [Rule::excludeIf($fornitore !== 'spid'), 'nullable', 'url:https', 'max:255'],
        ], ["$domini.regex" => 'Scrivi i domini separati da virgole, per esempio scuola.edu.it.', "$domini.required" => 'Indica almeno un dominio: senza, entrerebbe qualunque account Google.', "$emittente.url" => 'L\'indirizzo deve iniziare con https://.'], [$client => 'identificativo client']);
        if ($attivo && $fornitore === 'google' && Applicazione::googleAttiva()) {
            throw ValidationException::withMessages([$client => 'Google usa già l\'accesso del registro: spegni prima quel collegamento in Servizi collegati.']);
        }
        if ($fornitore === 'spid') {
            $indirizzo = rtrim($dati[$emittente] ?? '', '/');
            $this->segretoRichiesto($request, $segreto, $segreto, ($indirizzo ?: OpenId::EMITTENTI['spid']) !== $openId->emittente('spid'));
            Impostazione::scrivi($emittente, $indirizzo ?: null);
        } else {
            Impostazione::scrivi($domini, strtolower(preg_replace('/\s+/', '', $dati[$domini] ?? '')));
        }
        Impostazione::scrivi($client, $dati[$client] ?? null);
        if ($dati[$segreto] ?? null) {
            Segreti::scrivi($segreto, $dati[$segreto]);
        }
        if ($attivo && ! Segreti::leggi($segreto)) {
            Impostazione::scrivi("{$fornitore}_attivo", '0');
            throw ValidationException::withMessages([$segreto => 'Inserisci il segreto del client.']);
        }
        Impostazione::scrivi("{$fornitore}_attivo", $attivo ? '1' : '0');

        return $this->salvate('accesso con '.($fornitore === 'google' ? 'Google' : 'SPID e CIE'));
    }

    /** Controlla che il servizio risponda; identificativo e segreto si provano solo con un accesso vero. */
    public function provaFornitore(string $fornitore, OpenId $openId)
    {
        try {
            $openId->configurazione($fornitore, true);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto('Il servizio risponde e la sua configurazione è valida. Per la prova completa esci e accedi da un\'altra finestra.');
    }

    private function salvate(string $cosa)
    {
        LogAttivita::scrivi('impostazioni', null, ['sezione' => $cosa]);

        return $this->fatto('Impostazioni salvate.');
    }
}
