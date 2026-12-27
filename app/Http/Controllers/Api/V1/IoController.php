<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Profilo;
use App\Models\Api\Dispositivo;
use App\Models\Avviso;
use App\Models\Chiusura;
use App\Models\OraLezione;
use App\Services\Api\Dispositivi;
use App\Services\Azioni\Esito;
use Illuminate\Http\Request;

class IoController extends ApiController
{
    public function io(Request $request)
    {
        $u = $request->user();

        return $this->dati(Profilo::io($u, Avviso::where('user_id', $u->id)->whereNull('letto_il')->count()));
    }

    public function istituto()
    {
        $a = anno_corrente();

        return $this->dati(Profilo::istituto($a, OraLezione::orderBy('numero')->get(), $a ? Chiusura::where('al', '>=', $a->inizio->format('Y-m-d'))->where('dal', '<=', $a->fine->format('Y-m-d'))->orderBy('dal')->get() : []));
    }

    public function dispositivi(Request $request)
    {
        $questo = $request->attributes->get('dispositivo');

        return $this->lista(Dispositivo::with('applicazione')->where('user_id', $request->user()->id)->validi()->orderByDesc('ultimo_uso')->get(), fn ($d) => Profilo::dispositivo($d, $questo));
    }

    public function scollega(Request $request, Dispositivo $dispositivo, Dispositivi $dispositivi)
    {
        $this->consenti($dispositivo->user_id === $request->user()->id && $dispositivo->valido());
        $dispositivi->revoca($dispositivo, 'Scollegato dalla persona.');

        return $this->riuscita(new Esito('Dispositivo scollegato.'));
    }

    public function spinta(Request $request)
    {
        $dati = $request->validate(['piattaforma' => 'required|in:android,ios', 'token' => 'required|string|max:4096']);
        $request->attributes->get('dispositivo')->update(['spinta_piattaforma' => $dati['piattaforma'], 'spinta_token' => $dati['token']]);

        return $this->riuscita(new Esito('Dispositivo registrato. Per ora il registro non invia notifiche push.'));
    }

    public function togliSpinta(Request $request)
    {
        $request->attributes->get('dispositivo')->update(['spinta_piattaforma' => null, 'spinta_token' => null]);

        return $this->riuscita(new Esito('Codice eliminato.'));
    }
}
