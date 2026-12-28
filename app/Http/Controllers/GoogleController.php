<?php

namespace App\Http\Controllers;

use App\Models\Google\Azione;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\Sso\Applicazione;
use App\Models\User;
use App\Services\AccessoUnico;
use App\Services\EsportaTabella;
use App\Services\Google\Allineamento;
use App\Services\Google\Directory;
use App\Support\Segreti;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Google Workspace in una sola pagina: chi gestisce l'accesso e aggiornamento di account e gruppi. Solo il dirigente. */
class GoogleController extends Controller
{
    public static function modo(): string
    {
        return Applicazione::googleAttiva() ? 'registro' : (impostazione('google_attivo') === '1' ? 'google' : 'no');
    }

    public function index(Directory $google)
    {
        return view('impostazioni.google', [
            'modo' => self::modo(), 'servizio' => Applicazione::where('tipo', 'google')->first(), 'configurata' => $google->configurata(), 'chiave' => Directory::clientId(),
            'associati' => User::whereNotNull('account_scuola')->count(), 'azioni' => Azione::where('stato', '!=', 'fatta')->orderBy('id')->get()->groupBy('tipo'),
            'restano' => Azione::where('stato', 'da_fare')->count(), 'password' => Azione::whereNotNull('password')->count(), 'calcolato' => Impostazione::where('chiave', 'google_calcolato')->value('valore'),
        ]);
    }

    /** I due sensi sono alternativi: insieme si rimanderebbero l'accesso a vicenda. */
    public function modalita(Request $request)
    {
        $modo = $request->validate(['modo' => 'required|in:no,google,registro'])['modo'];
        $a = Applicazione::where('tipo', 'google')->first();
        if ($modo === 'google' && ! (impostazione('google_client') && Segreti::leggi('google_segreto') && impostazione('google_domini'))) {
            throw ValidationException::withMessages(['modo' => 'Prima salva ID client, segreto e domini di Google, qui sotto.']);
        }
        if ($modo === 'registro' && ! ($a?->ritorni && AccessoUnico::utilizzabile())) {
            throw ValidationException::withMessages(['modo' => 'Prima collega Google in Servizi collegati, con il suo indirizzo di ritorno. Il registro deve avere un indirizzo https://.']);
        }
        Impostazione::scrivi('google_attivo', $modo === 'google' ? '1' : '0');
        $a?->update(['attiva' => $modo === 'registro']);
        LogAttivita::scrivi('sicurezza', null, ['evento' => 'accesso con Google', 'modo' => $modo]);

        return $this->fatto(['no' => 'Registro e Google hanno accessi separati.', 'google' => 'Nel registro si entra anche con l\'account Google.', 'registro' => 'In Google si entra con le credenziali del registro.'][$modo]);
    }

    public function collega(Request $request)
    {
        $d = $request->validate([
            'google_admin' => 'required|email|max:150', 'sso_dominio' => ['required', 'max:100', 'regex:/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i'], 'google_unita' => ['nullable', 'max:100', 'regex:#^[^\\\\"<>]+$#'],
            'chiave' => 'nullable|file|max:20',
        ], ['sso_dominio.regex' => 'Scrivi solo il dominio, per esempio scuola.edu.it.'], ['google_admin' => 'amministratore', 'sso_dominio' => 'dominio', 'google_unita' => 'unità principale']);
        try {
            if ($f = $request->file('chiave')) {
                Directory::salvaChiave((string) file_get_contents($f->getRealPath()));
            } elseif (! Directory::clientId()) {
                throw new RuntimeException('Carica la chiave JSON dell\'account di servizio.');
            }
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['chiave' => $e->getMessage()]);
        }
        foreach (['google_admin' => strtolower($d['google_admin']), 'sso_dominio' => strtolower($d['sso_dominio']), 'google_unita' => trim($d['google_unita'] ?? '', '/ ') ?: null] as $k => $v) {
            Impostazione::scrivi($k, $v);
        }
        foreach (['google_crea', 'google_sposta', 'google_ogni_notte'] as $k) {
            Impostazione::scrivi($k, $request->boolean($k) ? '1' : '0');
        }
        Cache::forever('google.versione', Str::random(8)); // Cambiati i dati, serve un accesso nuovo.
        LogAttivita::scrivi('sicurezza', null, ['evento' => 'collegamento con la directory di Google modificato']);

        return $this->fatto('Collegamento salvato. Ora calcola le differenze: non viene modificato nulla.');
    }

    public function calcola(Allineamento $allineamento)
    {
        try {
            $r = $allineamento->calcola();
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }
        Impostazione::scrivi('google_calcolato', now()->format('Y-m-d H:i'));
        $risposta = $this->fatto($r['azioni'] ? "{$r['azioni']} modifiche da fare: controllale e poi applicale." : 'Google è già allineato con il registro.');

        return $r['avvisi'] ? $risposta->withErrors($r['avvisi']) : $risposta;
    }

    public function applica(Request $request, Allineamento $allineamento)
    {
        try {
            $restano = $allineamento->applica();
        } catch (RuntimeException $e) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 502) : back()->withErrors($e->getMessage());
        }

        return $request->expectsJson() ? response()->json(['restano' => $restano]) : $this->fatto($restano ? "Ne restano $restano: premi ancora Applica." : 'Google è aggiornato.');
    }

    /** Password temporanee dei nuovi account: si scaricano una volta sola. */
    public function password(EsportaTabella $esporta)
    {
        $righe = Azione::whereNotNull('password')->orderBy('testo')->get();
        abort_if($righe->isEmpty(), 404);
        $dati = $righe->map(fn ($a) => [$a->dati['cognome'], $a->dati['nome'], $a->dati['email'], $a->password]);
        Azione::whereIn('id', $righe->pluck('id'))->delete();
        LogAttivita::scrivi('sicurezza', null, ['evento' => 'password dei nuovi account Google scaricate', 'account' => $righe->count()]);

        return $esporta->risposta('csv', 'Account Google', ['Cognome', 'Nome', 'Account', 'Password temporanea'], $dati);
    }
}
