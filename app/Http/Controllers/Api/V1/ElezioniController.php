<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Urna;
use App\Models\Elezioni\Elezione;
use App\Models\Elezioni\Nomina;
use App\Services\Elezioni;
use Illuminate\Http\Request;

/** Solo consultazione: il voto resta nella pagina del registro, dove la segretezza non dipende da chi ha scritto l'app. */
class ElezioniController extends ApiController
{
    public function mie(Request $request, Elezioni $elezioni)
    {
        return $this->dati(['si_vota' => self::tutte($elezioni->daVotare($request->user()), Urna::daVotare(...)), 'nomine' => self::tutte(Nomina::with(['collegio.elezione', 'collegio.classe'])->where('user_id', $request->user()->id)->latest('id')->get(), Urna::nomina(...))]);
    }

    public function index(Request $request)
    {
        return $this->pagine(Elezione::with('annoScolastico')->visibiliA($request->user())->latest('apre')->paginate(20), Urna::elezione(...));
    }
}
