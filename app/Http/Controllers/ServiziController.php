<?php

namespace App\Http\Controllers;

use App\Enums\Ruolo;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\PreferenzaNotifiche;
use App\Models\Sso\Applicazione;
use App\Services\AvvisiAgenda;
use App\Services\Cns;
use App\Services\DueFattori;
use App\Services\IdentitaPropria;
use App\Services\Notifiche;
use App\Services\OpenId;
use App\Services\Posta;
use App\Services\Sms;
use App\Services\Telegram;
use App\Support\Segreti;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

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
            'sms' => app(Sms::class)->attivo(), 'ritardo' => AvvisiAgenda::RITARDO, 'https' => str_starts_with((string) config('app.url'), 'https://'),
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

    public function salvaSms(Request $request)
    {
        $chiavi = ['sms_url', 'sms_accesso', 'sms_intestazione', 'sms_formato', 'sms_campo_numero', 'sms_campo_testo', 'sms_campo_mittente', 'sms_mittente', 'sms_massimo'];
        if ($request->boolean('spegni')) {
            foreach ([...$chiavi, 'sms_chiave', 'sms_eventi'] as $c) {
                Impostazione::scrivi($c, null);
            }

            return $this->salvate('SMS spenti');
        }
        $campo = ['nullable', 'regex:/^[A-Za-z][A-Za-z0-9_.-]{0,49}$/'];
        $dati = $request->validate([
            'sms_url' => 'required|url:https|max:250', 'sms_accesso' => ['required', Rule::in(array_keys(Sms::ACCESSI))], 'sms_formato' => ['required', Rule::in(array_keys(Sms::FORMATI))],
            'sms_intestazione' => $campo, 'sms_campo_numero' => ['required', ...$campo], 'sms_campo_testo' => ['required', ...$campo], 'sms_campo_mittente' => $campo,
            'sms_mittente' => ['nullable', 'regex:/^(\+?\d{4,15}|[A-Za-z0-9 ]{3,11})$/'], 'sms_massimo' => 'required|integer|between:1,20000', 'sms_chiave' => 'nullable|string|max:500',
            'sms_eventi' => 'required|array', 'sms_eventi.*' => Rule::in(array_diff(array_keys(Notifiche::EVENTI), Sms::ESCLUSI)),
        ], ['sms_url.url' => 'L\'indirizzo del servizio deve iniziare con https://.', 'sms_mittente.regex' => 'Il mittente può essere un numero oppure un nome fino a 11 lettere e cifre.']);
        $this->segretoRichiesto($request, 'sms_chiave', 'sms_chiave', $dati['sms_url'] !== impostazione('sms_url'));
        if (! ($dati['sms_chiave'] ?? null) && ! Segreti::leggi('sms_chiave')) {
            throw ValidationException::withMessages(['sms_chiave' => 'Inserisci la chiave ricevuta dal fornitore.']);
        }
        foreach ($chiavi as $c) {
            Impostazione::scrivi($c, isset($dati[$c]) ? (string) $dati[$c] : null);
        }
        Impostazione::scrivi('sms_eventi', implode(',', $dati['sms_eventi']));
        if ($dati['sms_chiave'] ?? null) {
            Segreti::scrivi('sms_chiave', $dati['sms_chiave']);
        }

        return $this->salvate('servizio SMS');
    }

    public function provaSms(Request $request, Sms $sms)
    {
        $numero = Sms::normalizza($request->validate(['numero' => 'required|string|max:20'])['numero']);
        if (! $numero) {
            return back()->withErrors(['numero' => 'Scrivi un numero di cellulare.']);
        }
        try {
            $sms->manda($numero, 'Messaggio di prova dal registro elettronico.');
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto('Il fornitore ha accettato il messaggio di prova: controlla che arrivi.');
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

    public function accessi(OpenId $openId, IdentitaPropria $propria, Cns $cns)
    {
        return view('impostazioni.accessi', [
            'ruoli' => collect(Ruolo::cases())->mapWithKeys(fn ($r) => [$r->value => $r->etichetta()]), 'obbligatori' => DueFattori::ruoli(),
            'modoGoogle' => GoogleController::modo(), 'spid' => impostazione('spid_modo') !== 'propria' && $openId->attivo('spid'), 'emittente' => $openId->emittente('spid'),
            'propria' => $propria->attiva(), 'installata' => $propria->installata(), 'versione' => $propria->versione(), 'ultima' => Cache::get('identita.ultima'),
            'cns' => $cns->attiva(), 'autorita' => Storage::exists(Cns::AUTORITA) ? Carbon::createFromTimestamp(Storage::lastModified(Cns::AUTORITA), config('app.timezone')) : null,
            'stessoIndirizzo' => rtrim((string) config('app.url'), '/') === url('/'),
        ]);
    }

    public function salvaCodice(Request $request)
    {
        $dati = $request->validate(['ruoli' => 'nullable|array', 'ruoli.*' => Rule::enum(Ruolo::class)]);
        Impostazione::scrivi('due_fattori_ruoli', implode(',', $dati['ruoli'] ?? []));
        Impostazione::scrivi('due_fattori_non_con_spid', $request->boolean('non_con_spid') ? '1' : '0');

        app(Notifiche::class)->cambiatoDaAltri($request->user(), 'codice temporaneo', route('impostazioni.accessi'));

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
            if ($fornitore === 'google' || impostazione('spid_modo') !== 'propria') {
                Impostazione::scrivi("{$fornitore}_attivo", '0');
            }
            throw ValidationException::withMessages([$segreto => 'Inserisci il segreto del client.']);
        }
        // Gateway del Ministero e installazione propria sono alternativi: accenderne uno spegne l'altro.
        if ($fornitore !== 'spid') {
            Impostazione::scrivi('google_attivo', $attivo ? '1' : '0');
        } elseif ($attivo || impostazione('spid_modo') !== 'propria') {
            Impostazione::scrivi('spid_attivo', $attivo ? '1' : '0');
            Impostazione::scrivi('spid_modo', 'ministero');
        }

        return $this->salvate('accesso con '.($fornitore === 'google' ? 'Google' : 'SPID e CIE'));
    }

    /** Indirizzo dedicato, diverso da quello del registro. */
    private function dedicato(Request $request, string $campo, bool $attivo): ?string
    {
        $v = $request->validate([$campo => [Rule::requiredIf($attivo), 'nullable', 'url:https', 'max:255', 'regex:#^https://[^/?\#]+/?$#']], ["$campo.required" => 'Scrivi l\'indirizzo dedicato.', "$campo.url" => 'L\'indirizzo deve iniziare con https://.', "$campo.regex" => 'Scrivi solo https:// e il nome, senza altro dopo.'])[$campo] ?? null;
        if ($v && strtolower((string) parse_url($v, PHP_URL_HOST)) === strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))) {
            throw ValidationException::withMessages([$campo => 'Serve un indirizzo diverso da quello del registro.']);
        }

        return $v ? strtolower(rtrim($v, '/')) : null;
    }

    public function salvaPropria(Request $request, IdentitaPropria $propria)
    {
        $attivo = $request->boolean('propria_attiva');
        Impostazione::scrivi('spid_propria_indirizzo', $this->dedicato($request, 'spid_propria_indirizzo', $attivo));
        Impostazione::scrivi('spid_propria_auto', $request->boolean('spid_propria_auto') ? '1' : '0');
        if ($attivo && ! $propria->installata()) {
            throw ValidationException::withMessages(['propria_attiva' => 'Indirizzo salvato. Prima di mostrare l\'accesso va completata l\'installazione sul server.']);
        }
        if ($attivo || impostazione('spid_modo') === 'propria') {
            Impostazione::scrivi('spid_attivo', $attivo ? '1' : '0');
            Impostazione::scrivi('spid_modo', $attivo ? 'propria' : 'ministero');
        }

        return $this->salvate('SPID e CIE installati a scuola');
    }

    public function salvaCns(Request $request)
    {
        $attivo = $request->boolean('cns_attivo');
        Impostazione::scrivi('cns_indirizzo', $this->dedicato($request, 'cns_indirizzo', $attivo));
        Impostazione::scrivi('cns_attivo', $attivo ? '1' : '0');

        return $this->salvate('accesso con la CNS');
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
