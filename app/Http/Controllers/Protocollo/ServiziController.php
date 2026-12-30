<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\Impostazione;
use App\Models\Protocollo\Versamento;
use App\Services\Conservatore;
use App\Services\MarcaTemporale;
use App\Services\PacchettiProtocollo;
use App\Services\SigilloElettronico;
use App\Support\Segreti;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Servizi esterni a pagamento: marca temporale, sigillo elettronico e conservatore. Spenti finché la scuola non li configura. */
class ServiziController extends Controller
{
    private const CAMPI = [
        'marca' => ['marca_url', 'marca_utente', 'marca_automatica', 'marca_password'],
        'sigillo' => ['sigillo_url', 'sigillo_accesso', 'sigillo_utente', 'sigillo_credenziale', 'sigillo_segreto', 'sigillo_pin'],
        'conservatore' => ['conservatore_modo', 'conservatore_url', 'conservatore_utente', 'conservatore_impronta', 'conservatore_automatico', 'conservatore_password'],
    ];

    private const SEGRETI = ['marca_password', 'sigillo_segreto', 'sigillo_pin', 'conservatore_password'];

    public function index()
    {
        return view('protocollo.impostazioni.servizi');
    }

    public function salva(Request $request, string $servizio)
    {
        if ($request->boolean('spegni')) {
            foreach (self::CAMPI[$servizio] as $c) {
                Impostazione::scrivi($c, null);
            }

            return $this->fatto('Servizio spento e credenziali cancellate.');
        }
        $d = $request->validate(match ($servizio) {
            'marca' => ['marca_url' => 'required|url:https|max:250', 'marca_utente' => 'nullable|string|max:150', 'marca_password' => 'nullable|string|max:300'],
            'sigillo' => ['sigillo_url' => 'required|url:https|max:250', 'sigillo_accesso' => ['required', Rule::in(array_keys(SigilloElettronico::ACCESSI))], 'sigillo_utente' => 'required|string|max:200', 'sigillo_segreto' => 'nullable|string|max:500', 'sigillo_credenziale' => 'required|string|max:200', 'sigillo_pin' => 'nullable|string|max:100'],
            'conservatore' => ['conservatore_modo' => ['required', Rule::in(array_keys(Conservatore::MODI))], 'conservatore_url' => ['required', 'max:250', $request->input('conservatore_modo') === 'sftp' ? 'regex:#^sftp://[A-Za-z0-9.-]+(:\d{1,5})?(/[^\s?\#]*)?$#' : 'url:https'], 'conservatore_utente' => 'nullable|string|max:150', 'conservatore_password' => 'nullable|string|max:300', 'conservatore_impronta' => ['nullable', 'required_if:conservatore_modo,sftp', 'regex:#^(SHA256:)?[A-Za-z0-9+/]{43}=?$#']],
        }, ['*.url' => 'L\'indirizzo deve iniziare con https://.', 'conservatore_url.regex' => 'L\'indirizzo deve essere del tipo sftp://server.it/cartella.', 'conservatore_impronta.required_if' => 'Serve l\'impronta del server: la fornisce il conservatore.', 'conservatore_impronta.regex' => 'L\'impronta è quella SHA-256 della chiave del server, di 43 caratteri.']);
        $url = "{$servizio}_url";
        $cambiato = impostazione($url) && $d[$url] !== impostazione($url);
        foreach (array_intersect(self::CAMPI[$servizio], self::SEGRETI) as $c) {
            // Una password salvata non deve partire verso un indirizzo nuovo.
            if ($cambiato && empty($d[$c]) && Segreti::leggi($c)) {
                throw ValidationException::withMessages([$c => 'Hai cambiato indirizzo: scrivi di nuovo la password.']);
            }
        }
        if ($servizio === 'sigillo' && empty($d['sigillo_segreto']) && ! Segreti::leggi('sigillo_segreto')) {
            throw ValidationException::withMessages(['sigillo_segreto' => 'Scrivi il segreto o la password ricevuta dal fornitore.']);
        }
        if (isset($d['conservatore_impronta'])) {
            $d['conservatore_impronta'] = rtrim(str_replace('SHA256:', '', $d['conservatore_impronta']), '=');
        }
        foreach ($d as $k => $v) {
            if (! in_array($k, self::SEGRETI, true)) {
                Impostazione::scrivi($k, $v);
            } elseif ($v) {
                Segreti::scrivi($k, $v);
            }
        }
        foreach (['marca' => 'marca_automatica', 'conservatore' => 'conservatore_automatico'] as $s => $c) {
            if ($s === $servizio) {
                Impostazione::scrivi($c, $request->boolean($c) ? '1' : '0');
            }
        }

        return $this->fatto('Servizio salvato.');
    }

    /** Marca di prova su un'impronta qualsiasi: non tocca nessun documento. */
    public function provaMarca(MarcaTemporale $marca)
    {
        try {
            $m = $marca->chiedi(hash('sha256', random_bytes(32)));
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto("Funziona: {$m['autorita']} ha risposto con l'ora {$m['ora']->format('d/m/Y H:i:s')}.");
    }

    /** Prepara di nuovo il pacchetto di quei giorni e lo spedisce. */
    public function invia(Request $request, Versamento $versamento, PacchettiProtocollo $pacchetti, Conservatore $conservatore)
    {
        abort_unless(Conservatore::attivo() && ! $versamento->consegnato_il && ! $versamento->inviato_il, 422);
        set_time_limit(1200);
        try {
            [$file, $v] = $pacchetti->versamento($versamento->dal, $versamento->al, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }
        $v = $conservatore->invia($file, $v);
        if ($v->errore) {
            return back()->withErrors($v->errore);
        }
        $versamento->delete();

        return $this->fatto('Pacchetto inviato. Quando arriva il rapporto di versamento, annota la consegna.');
    }
}
