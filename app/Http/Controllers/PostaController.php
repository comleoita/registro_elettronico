<?php

namespace App\Http\Controllers;

use App\Mail\Messaggio;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Services\CaselleInArrivo;
use App\Services\Google\Directory;
use App\Services\Notifiche;
use App\Services\Posta;
use App\Services\PostaRegistro;
use App\Support\Collegamento;
use App\Support\Segreti;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/** Le due caselle della scuola, ordinaria e PEC: arrivo, uscita e conferme automatiche. Le password si sostituiscono ma non si rileggono. */
class PostaController extends Controller
{
    public function index(Posta $posta, CaselleInArrivo $arrivo)
    {
        return view('impostazioni.posta', ['google' => app(Directory::class)->configurata(), 'caselle' => collect(Posta::CASELLE)->map(fn ($n, $c) => ['nome' => $n, 'arrivo' => $arrivo->attiva($c), 'uscita' => $posta->attiva($c), 'configurata' => (bool) impostazione(Posta::chiave($c, 'host'))])]);
    }

    public function update(Request $request, string $casella, CaselleInArrivo $arrivo)
    {
        $host = ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'];
        $d = $request->validate([
            "$casella.in_tipo" => ['required', Rule::in(array_keys(CaselleInArrivo::PROTOCOLLI))], "$casella.in_host" => ["required_if:$casella.in_attiva,1", ...$host], "$casella.in_porta" => 'nullable|integer|between:1,65535',
            "$casella.in_utente" => "nullable|required_if:$casella.in_attiva,1|string|max:190", "$casella.in_password" => 'nullable|string|max:500', "$casella.in_cartella" => 'nullable|string|max:100',
            "$casella.out_host" => $host, "$casella.out_porta" => 'nullable|integer|between:1,65535', "$casella.out_protezione" => ['required', Rule::in(array_keys(Posta::PROTEZIONI))],
            "$casella.out_utente" => 'nullable|string|max:200', "$casella.out_password" => 'nullable|string|max:500', "$casella.out_mittente" => "nullable|required_with:$casella.out_host|email|max:200",
        ], ["$casella.in_host.regex" => 'Indica solo il nome del server, per esempio imap.scuola.it.', "$casella.out_host.regex" => 'Indica solo il nome del server, per esempio smtp.scuola.it.', "$casella.in_host.required_if" => 'Per leggere la casella serve il server.', "$casella.in_utente.required_if" => 'Per leggere la casella serve il nome utente.', "$casella.out_mittente.required_with" => 'Per inviare serve l\'indirizzo del mittente.'])[$casella];
        $si = fn (string $c) => $request->boolean("$casella.$c");
        $d['in_porta'] ??= CaselleInArrivo::PORTE[$d['in_tipo']];
        $d['out_porta'] ??= $d['out_protezione'] === 'ssl' ? 465 : 587;
        $in = fn (string $c) => "casella_{$casella}_$c";
        $out = fn (string $c) => Posta::chiave($casella, $c);

        // Se cambia il server serve di nuovo la password: altrimenti quella salvata finirebbe a un server scelto da altri.
        $altro = fn (string $nuovo, string $chiave) => (string) impostazione($chiave) !== '' && $nuovo !== (string) impostazione($chiave);
        if (($d['in_host'] ?? null) && empty($d['in_password']) && Segreti::leggi($in('password')) && ($altro($d['in_host'], $in('host')) || $altro((string) $d['in_porta'], $in('porta')))) {
            throw ValidationException::withMessages(["$casella.in_password" => 'Hai cambiato server in arrivo: inserisci di nuovo la password.']);
        }
        if (($d['out_host'] ?? null) && empty($d['out_password']) && Segreti::leggi($out('password')) && ($altro($d['out_host'], $out('host')) || $altro((string) $d['out_porta'], $out('porta')) || $altro($d['out_protezione'], $out('protezione')))) {
            throw ValidationException::withMessages(["$casella.out_password" => 'Hai cambiato server in uscita: inserisci di nuovo la password.']);
        }
        if ($si('in_attiva') && empty($d['in_password']) && ! Segreti::leggi($in('password'))) {
            throw ValidationException::withMessages(["$casella.in_password" => 'Per leggere la casella serve la password.']);
        }
        if ((($casella === 'peo' && $si('conferma_ricezione')) || $si('conferma_protocollo')) && empty($d['out_host']) && ! ($casella === 'peo' && config('mail.default') !== 'log')) {
            throw ValidationException::withMessages(["$casella.out_host" => 'Per inviare le conferme serve il server in uscita di questa casella.']);
        }

        // La lettura senza cifratura vale solo per il server per cui è stata impostata.
        if (($d['in_host'] ?? '') !== (string) impostazione($in('host'))) {
            Impostazione::scrivi($in('protezione'), null);
        }
        // Una casella diversa si legge da capo: i segni di quella di prima non valgono.
        if (($d['in_host'] ?? '') !== (string) impostazione($in('host')) || ($d['in_utente'] ?? '') !== (string) impostazione($in('utente')) || $d['in_tipo'] !== impostazione($in('tipo'), 'imap') || ($d['in_cartella'] ?? '') !== (string) impostazione($in('cartella'))) {
            Impostazione::scrivi($in('ultimo'), null);
            Impostazione::scrivi($in('errore'), null);
        }
        foreach (['tipo', 'host', 'porta', 'utente', 'cartella'] as $c) {
            Impostazione::scrivi($in($c), isset($d["in_$c"]) ? (string) $d["in_$c"] : null);
        }
        foreach (['host', 'porta', 'protezione', 'utente', 'mittente'] as $c) {
            Impostazione::scrivi($out($c), isset($d["out_$c"]) ? (string) $d["out_$c"] : null);
        }
        foreach (['in' => $in, 'out' => $out] as $verso => $chiave) {
            if (! empty($d["{$verso}_password"])) {
                Segreti::scrivi($chiave('password'), $d["{$verso}_password"]);
            } elseif (empty($d["{$verso}_host"])) {
                Segreti::scrivi($chiave('password'), null); // Tolto il server, non si conserva la password.
            }
        }
        Impostazione::scrivi($in('attiva'), $si('in_attiva') ? '1' : '0');
        Impostazione::scrivi($in('conferma_ricezione'), $casella === 'peo' && $si('conferma_ricezione') ? '1' : '0');
        Impostazione::scrivi($in('conferma_protocollo'), $si('conferma_protocollo') ? '1' : '0');
        LogAttivita::scrivi('impostazioni', null, ['sezione' => Posta::CASELLE[$casella]]);
        app(Notifiche::class)->cambiatoDaAltri($request->user(), Posta::CASELLE[$casella], route('impostazioni.posta'));

        $arrivo->inizia($casella);

        return $this->fatto(Posta::CASELLE[$casella].': impostazioni salvate.');
    }

    /** Indirizzo per le sole comunicazioni del registro: avvisi, credenziali e recupero della password. */
    public function registro(Request $request, PostaRegistro $registro, Directory $google)
    {
        if (! $request->boolean('registro.attiva')) {
            Impostazione::scrivi('registro_posta_attiva', '0');
            LogAttivita::scrivi('impostazioni', null, ['sezione' => 'Posta del registro', 'attiva' => 'no']);
            app(Notifiche::class)->cambiatoDaAltri($request->user(), 'posta del registro', route('impostazioni.posta'));

            return $this->fatto('Le comunicazioni del registro partono dalla posta ordinaria della scuola.');
        }
        $modo = $request->validate(['registro.modo' => ['nullable', Rule::in(array_keys(PostaRegistro::MODI))]])['registro']['modo'] ?? 'smtp';
        if ($modo === 'google') {
            $request->merge(['registro' => ['google' => Str::lower(trim((string) $request->input('registro.google')))] + $request->input('registro')]);
            $nome = $request->validate(['registro.google' => ['required', 'max:64', 'regex:/^[a-z0-9]([a-z0-9._-]*[a-z0-9])?$/']], ['registro.google.regex' => 'Scrivi solo la parte prima della chiocciola, con lettere, numeri, punti e trattini.', 'registro.google.required' => 'Scrivi l\'indirizzo da usare.'])['registro']['google'];
            // Creare un account in Google resta riservato al dirigente, come nella pagina di Google Workspace.
            $this->consenti($request->user()->dirigente() || "$nome@".impostazione('sso_dominio') === impostazione('registro_posta_google'));
            abort_unless($google->configurata(), 422, 'Prima collega Google Workspace.');
            $registro->preparaGoogle($nome);
        } else {
            $d = $request->validate([
                'registro.host' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'], 'registro.porta' => 'nullable|integer|between:1,65535', 'registro.protezione' => ['required', Rule::in(array_keys(Posta::PROTEZIONI))],
                'registro.utente' => 'nullable|string|max:200', 'registro.password' => 'nullable|string|max:500', 'registro.mittente' => 'required|email|max:200',
            ], ['registro.host.required' => 'Scrivi il server SMTP.', 'registro.host.regex' => 'Indica solo il nome del server, per esempio smtp.scuola.it.', 'registro.mittente.required' => 'Scrivi l\'indirizzo del mittente.'])['registro'];
            $d['porta'] ??= $d['protezione'] === 'ssl' ? 465 : 587;
            $k = fn (string $c) => Posta::chiave('registro', $c);
            // Se cambia il server serve di nuovo la password: altrimenti quella salvata finirebbe a un server scelto da altri.
            if (empty($d['password']) && Segreti::leggi($k('password')) && collect(['host', 'porta', 'protezione'])->contains(fn ($c) => (string) $d[$c] !== (string) impostazione($k($c)))) {
                throw ValidationException::withMessages(['registro.password' => 'Hai cambiato server: inserisci di nuovo la password.']);
            }
            $registro->salvaSmtp($d);
        }
        Impostazione::scrivi('registro_posta_modo', $modo);
        Impostazione::scrivi('registro_posta_attiva', '1');
        LogAttivita::scrivi('impostazioni', null, ['sezione' => 'Posta del registro', 'attiva' => 'si', 'modo' => $modo]);
        app(Notifiche::class)->cambiatoDaAltri($request->user(), 'posta del registro', route('impostazioni.posta'));

        return $this->fatto($modo === 'google' && impostazione('registro_posta_google_pronta') !== '1' ? 'Indirizzo pronto in Google: può servire qualche minuto prima che spedisca.' : 'Le comunicazioni del registro partono dal loro indirizzo.');
    }

    public function provaRegistro(Request $request, Posta $posta)
    {
        abort_unless(Posta::separata(), 422, 'Prima attiva l\'indirizzo del registro.');

        // Con la prova si vede l'errore di Google, senza passare dalla posta ordinaria.
        return $this->provaInvio($request, 'registro', $posta);
    }

    public function provaArrivo(string $casella, CaselleInArrivo $arrivo)
    {
        if (! $arrivo->attiva($casella)) {
            return back()->withErrors('Prima inserisci i dati della posta in arrivo e accendi la lettura.');
        }
        try {
            $arrivo->prova($casella);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto('La casella risponde. I nuovi messaggi arrivano ogni dieci minuti fra quelli da protocollare.');
    }

    public function provaInvio(Request $request, string $casella, Posta $posta)
    {
        $a = $request->validate(['destinatario' => 'required|email|max:200'])['destinatario'];
        abort_unless($posta->attiva($casella), 422, 'Prima configura la posta in uscita.');
        try {
            $posta->invia($a, new Messaggio('Messaggio di prova', ['L\'invio dal registro elettronico funziona.'], Collegamento::verso('home'), motivo: 'Messaggio di prova chiesto dalla dirigenza.'), $casella, ripiego: false);
        } catch (Throwable $e) {
            return back()->withErrors('Invio non riuscito: '.Str::limit(strip_tags($e->getMessage()), 250));
        }

        return $this->fatto("Messaggio di prova inviato a $a.");
    }
}
