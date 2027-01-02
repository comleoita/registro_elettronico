<?php

namespace App\Http\Controllers;

use App\Models\Protocollo\Documento;
use App\Services\CopieProtocollate;
use App\Services\FirmeProtocollo;
use FirmaTessera\Modelli\Firma;
use FirmaTessera\Servizi\FirmeDigitali;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Richieste di firma digitale dalla pagina del protocollo. Le pagine di chi firma sono nel pacchetto firma-tessera. */
class FirmaController extends Controller
{
    public function chiedi(Request $request, Documento $documento, FirmeProtocollo $firme)
    {
        $d = $request->validate(['persone' => 'required|array|max:10', 'persone.*' => [Rule::exists('users', 'id')->where('attivo', true)->whereNotIn('ruolo', ['studente', 'genitore'])], 'nota' => 'nullable|string|max:300']);
        $this->consenti($documento->registrazione->apre($request->user()));
        $n = $firme->chiedi($documento, $d['persone'], $d['nota'] ?? null, $request->user());

        return $this->fatto($n ? ($n === 1 ? 'Firma richiesta.' : "$n firme richieste.") : 'Queste persone hanno già il documento.');
    }

    public function togli(Request $request, Firma $firma, FirmeDigitali $firme)
    {
        $r = FirmeProtocollo::registrazione($firma) ?? abort(404);
        $this->consenti($r->apre($request->user()));
        try {
            $firme->togli($firma);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return $this->fatto('Richiesta di firma tolta.');
    }

    /** Copia firmata, per chi può aprire il documento nel protocollo. */
    public function copia(Request $request, Firma $firma)
    {
        $this->consenti((bool) FirmeProtocollo::registrazione($firma)?->apre($request->user()));
        abort_unless($firma->stato === 'firmata', 404);

        return CopieProtocollate::risposta($firma->contenuto(), $firma->nome);
    }
}
