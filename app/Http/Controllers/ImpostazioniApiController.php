<?php

namespace App\Http\Controllers;

use App\Enums\Ruolo;
use App\Http\Api\Contratto;
use App\Http\Api\Errori;
use App\Http\Api\OpenApi;
use App\Models\Api\Dispositivo;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\Sso\Applicazione;
use App\Services\AccessoUnico;
use App\Services\Api\Dispositivi;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** API per l'app: il dirigente le accende e riconosce le app, la dirigenza scollega i dispositivi. */
class ImpostazioniApiController extends Controller
{
    /** Schema personale con il dominio al contrario (RFC 8252, 7.1), per esempio it.edu.scuola.app:/ritorno. */
    private const SCHEMA = '~^[a-z][a-z0-9+-]*(\.[a-z0-9+-]+)+:/(?!/)[^\s#]*$~i';

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));

        return view('api.index', [
            'attive' => impostazione('api_attive', '0') === '1', 'utilizzabile' => AccessoUnico::utilizzabile(), 'emittente' => AccessoUnico::emittente(),
            'applicazioni' => Applicazione::where('tipo', 'app')->orderBy('nome')->get(), 'ruoli' => collect(Ruolo::cases())->mapWithKeys(fn ($r) => [$r->value => $r->etichetta()]),
            'collegati' => Dispositivo::validi()->toBase()->selectRaw('applicazione_id, count(*) as n')->groupBy('applicazione_id')->pluck('n', 'applicazione_id'),
            'dispositivi' => Dispositivo::with(['user', 'applicazione'])->validi()->when($q !== '', fn ($w) => $w->whereHas('user', fn ($u) => $u->where('cognome', 'like', "%$q%")->orWhere('username', 'like', "%$q%")))->orderByDesc('ultimo_uso')->orderByDesc('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function attiva(Request $request)
    {
        $accendi = $request->validate(['attive' => 'required|boolean'])['attive'];
        if ($accendi && ! AccessoUnico::utilizzabile()) {
            throw ValidationException::withMessages(['attive' => 'Il registro deve essere pubblicato con un indirizzo https://.']);
        }
        Impostazione::scrivi('api_attive', $accendi ? '1' : '0');
        LogAttivita::scrivi('sicurezza', null, ['evento' => $accendi ? 'API accese' : 'API spente']);

        return $this->fatto($accendi ? 'API accese.' : 'API spente: nessuna app può più leggere o scrivere nel registro.', 'impostazioni.api.index');
    }

    private function dati(Request $request): array
    {
        $d = $request->validate(['nome' => 'required|string|max:100', 'ritorni' => 'required|string|max:3000', 'ruoli' => 'required|array', 'ruoli.*' => Rule::enum(Ruolo::class)], [], ['ritorni' => 'indirizzi di ritorno', 'ruoli' => 'chi può usarla']);
        $d['ritorni'] = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $d['ritorni'])))));
        foreach ($d['ritorni'] as $r) {
            $web = parse_url($r);
            $valido = preg_match(self::SCHEMA, $r) || (($web['scheme'] ?? '') === 'https' && ! empty($web['host']) && ! isset($web['fragment']) && ! isset($web['user']))
                || preg_match('~^http://(127\.0\.0\.1|\[::1\])(:\d{1,5})?(/[^\s#]*)?$~', $r);
            if (! $valido || strlen($r) > 500) {
                throw ValidationException::withMessages(['ritorni' => "\"$r\" non va bene: usa un indirizzo https:// oppure uno schema dell'app con il dominio al contrario, per esempio it.edu.scuola.app:/ritorno."]);
            }
        }

        return $d + ['attiva' => $request->boolean('attiva')];
    }

    public function store(Request $request)
    {
        $a = Applicazione::create($this->dati($request) + ['tipo' => 'app', 'client_id' => 'app-'.Str::lower(Str::random(20)), 'segreto' => '']);
        LogAttivita::scrivi('sicurezza', $a, ['evento' => 'app riconosciuta']);

        return $this->fatto('App aggiunta: il suo Client ID è nell\'elenco.', 'impostazioni.api.index');
    }

    public function update(Request $request, Applicazione $applicazione, Dispositivi $dispositivi)
    {
        abort_unless($applicazione->app(), 404);
        $applicazione->update($this->dati($request));
        if (! $applicazione->attiva) {
            $dispositivi->revocaTutti('L\'app non è più autorizzata dalla scuola.', $applicazione);
        }
        LogAttivita::scrivi('sicurezza', $applicazione, ['evento' => 'app '.($applicazione->attiva ? 'modificata, attiva' : 'modificata, spenta')]);

        return $this->fatto('App aggiornata.', 'impostazioni.api.index');
    }

    public function destroy(Applicazione $applicazione)
    {
        abort_unless($applicazione->app(), 404);
        LogAttivita::scrivi('sicurezza', $applicazione, ['evento' => 'app eliminata', 'nome' => $applicazione->nome]);
        $applicazione->delete();

        return $this->fatto('App eliminata: i dispositivi che la usavano sono scollegati.', 'impostazioni.api.index');
    }

    public function scollega(Dispositivo $dispositivo, Dispositivi $dispositivi)
    {
        if ($dispositivo->valido()) {
            $dispositivi->revoca($dispositivo, 'Scollegato dalla dirigenza.');
        }

        return $this->fatto('Dispositivo scollegato.');
    }

    public function scollegaTutti(Dispositivi $dispositivi)
    {
        $n = $dispositivi->revocaTutti('Tutti i dispositivi scollegati dalla dirigenza.');
        LogAttivita::scrivi('sicurezza', null, ['evento' => 'app scollegate da tutti i dispositivi', 'dispositivi' => $n]);

        return $this->fatto("Dispositivi scollegati: $n. Per usare l'app bisogna accedere di nuovo.", 'impostazioni.api.index');
    }

    public function funzioni()
    {
        return view('api.funzioni', ['gruppi' => Contratto::gruppi(), 'rotte' => collect(Contratto::rotte())->groupBy('gruppo')]);
    }

    public function descrizione()
    {
        return Dispositivi::attive() ? response()->json(OpenApi::documento(), 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : Errori::risposta('api_spente');
    }
}
