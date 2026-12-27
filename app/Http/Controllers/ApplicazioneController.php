<?php

namespace App\Http\Controllers;

use App\Enums\Ruolo;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\Sso\Applicazione;
use App\Models\Sso\Concessione;
use App\Models\User;
use App\Services\AccessoUnico;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Servizi esterni collegati e account della scuola: li gestisce solo il dirigente. */
class ApplicazioneController extends Controller
{
    private const DOMINIO = '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/';

    public function index()
    {
        return view('sso.index', [
            'applicazioni' => Applicazione::where('tipo', '!=', 'app')->orderBy('nome')->get(), 'ruoli' => collect(Ruolo::cases())->mapWithKeys(fn ($r) => [$r->value => $r->etichetta()]),
            'emittente' => AccessoUnico::emittente(), 'utilizzabile' => AccessoUnico::utilizzabile(), 'dominio' => impostazione('sso_dominio'), 'associati' => User::whereNotNull('account_scuola')->count(),
        ]);
    }

    private function dati(Request $request, ?Applicazione $a): array
    {
        $d = $request->validate([
            'nome' => 'required|string|max:100', 'tipo' => [Rule::excludeIf($a !== null), 'required', Rule::in(['google', 'sito'])], 'ritorni' => 'nullable|string|max:3000',
            'ruoli' => 'required|array', 'ruoli.*' => Rule::enum(Ruolo::class),
        ], [], ['ritorni' => 'indirizzi di ritorno']);
        $d['ritorni'] = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $d['ritorni'] ?? '')))));
        foreach ($d['ritorni'] as $r) {
            $p = parse_url($r);
            $locale = app()->environment('local', 'testing') && in_array($p['host'] ?? '', ['localhost', '127.0.0.1'], true);
            if (! filter_var($r, FILTER_VALIDATE_URL) || isset($p['fragment']) || isset($p['user']) || strlen($r) > 500 || ! (($p['scheme'] ?? '') === 'https' || (($p['scheme'] ?? '') === 'http' && $locale))) {
                throw ValidationException::withMessages(['ritorni' => 'Ogni indirizzo deve essere completo e iniziare con https://.']);
            }
        }
        $d['attiva'] = $request->boolean('attiva');
        if ($d['attiva'] && ! $d['ritorni']) {
            throw ValidationException::withMessages(['ritorni' => 'Per attivare il servizio indica almeno un indirizzo di ritorno.']);
        }
        if ($d['attiva'] && ! AccessoUnico::utilizzabile()) {
            throw ValidationException::withMessages(['attiva' => 'Il registro deve essere pubblicato con un indirizzo https://.']);
        }
        if ($d['attiva'] && ($a->tipo ?? $d['tipo']) === 'google' && impostazione('google_attivo') === '1') {
            throw ValidationException::withMessages(['attiva' => 'Prima spegni "Entra con Google" in Accessi e sicurezza: i due servizi si rimanderebbero l\'accesso a vicenda.']);
        }

        return $d;
    }

    public function store(Request $request)
    {
        $segreto = Str::random(48);
        $a = Applicazione::create($this->dati($request, null) + ['client_id' => 'registro-'.Str::lower(Str::random(20)), 'segreto' => hash('sha256', $segreto)]);
        LogAttivita::scrivi('sicurezza', $a, ['evento' => 'servizio esterno creato']);

        return redirect()->route('impostazioni.servizi.index')->with('servizio', [$a->id, $segreto]);
    }

    public function update(Request $request, Applicazione $applicazione)
    {
        abort_if($applicazione->app(), 404);
        $applicazione->update($this->dati($request, $applicazione));
        LogAttivita::scrivi('sicurezza', $applicazione, ['evento' => 'servizio esterno '.($applicazione->attiva ? 'modificato, attivo' : 'modificato, spento')]);

        return $this->fatto('Servizio aggiornato.', 'impostazioni.servizi.index');
    }

    public function segreto(Applicazione $applicazione)
    {
        abort_if($applicazione->app(), 404);
        $segreto = Str::random(48);
        $applicazione->update(['segreto' => hash('sha256', $segreto)]);
        Concessione::where('applicazione_id', $applicazione->id)->delete();
        LogAttivita::scrivi('sicurezza', $applicazione, ['evento' => 'servizio esterno '.'nuovo segreto']);

        return redirect()->route('impostazioni.servizi.index')->with('servizio', [$applicazione->id, $segreto]);
    }

    public function destroy(Applicazione $applicazione)
    {
        abort_if($applicazione->app(), 404);
        LogAttivita::scrivi('sicurezza', $applicazione, ['evento' => 'servizio esterno '.'eliminato', 'nome' => $applicazione->nome]);
        $applicazione->delete();

        return $this->fatto('Servizio eliminato.', 'impostazioni.servizi.index');
    }

    /** Associa nomeutente@dominio a chi non ha ancora un account; gli abbinamenti già fatti non cambiano. */
    public function completa(Request $request)
    {
        $request->merge(['dominio' => Str::lower(trim((string) $request->input('dominio')))]);
        $d = $request->validate(['dominio' => ['required', 'max:100', 'regex:'.self::DOMINIO], 'ruoli_account' => 'required|array', 'ruoli_account.*' => Rule::enum(Ruolo::class)], ['dominio.regex' => 'Scrivi solo il dominio, per esempio scuola.edu.it.'], ['ruoli_account' => 'ruoli']);
        Impostazione::scrivi('sso_dominio', $d['dominio']);
        $fatti = DB::transaction(function () use ($d) {
            $presi = User::whereNotNull('account_scuola')->pluck('account_scuola')->flip();
            $n = 0;
            foreach (User::whereNull('account_scuola')->where('attivo', true)->whereIn('ruolo', $d['ruoli_account'])->orderBy('id')->get() as $u) {
                $email = Str::lower((string) $u->email);
                $account = $u->email_verificata_il && str_ends_with($email, '@'.$d['dominio']) ? $email : Str::lower($u->username).'@'.$d['dominio'];
                if (! $presi->has($account)) {
                    $u->forceFill(['account_scuola' => $account])->saveQuietly();
                    $presi[$account] = true;
                    $n++;
                }
            }

            return $n;
        });
        LogAttivita::scrivi('sicurezza', null, ['evento' => 'account della scuola', 'associati' => $fatti]);

        return $this->fatto("Account associati: $fatti. Controllali in Utenze e credenziali prima di attivare Google.", 'impostazioni.servizi.index');
    }

    public function account(Request $request, User $utente)
    {
        $request->merge(['account_scuola' => Str::lower(trim((string) $request->input('account_scuola'))) ?: null]);
        $d = $request->validate(['account_scuola' => ['nullable', 'email', 'max:191', Rule::unique('users')->ignore($utente->id)]], ['account_scuola.unique' => 'Questo account è già associato a un\'altra utenza.'], ['account_scuola' => 'account della scuola']);
        $utente->forceFill($d)->save();
        LogAttivita::scrivi('sicurezza', $utente, ['evento' => 'account della scuola', 'account' => $d['account_scuola'] ?? 'tolto']);

        return $this->fatto('Account della scuola aggiornato.');
    }
}
