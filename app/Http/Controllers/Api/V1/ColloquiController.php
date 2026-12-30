<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Ricevimento;
use App\Models\DisponibilitaColloquio;
use App\Models\Materiale;
use App\Models\PrenotazioneColloquio;
use App\Services\Azioni\Colloqui;
use App\Services\Azioni\Materiali;
use Illuminate\Http\Request;

class ColloquiController extends ApiController
{
    public function __construct(private Colloqui $colloqui, private Materiali $materiali) {}

    public function index(Request $request)
    {
        return $this->lista($this->colloqui->index($request)['disponibilita'], Ricevimento::ricevimento(...));
    }

    public function store(Request $request)
    {
        return $this->riuscita($this->colloqui->store($request));
    }

    public function update(Request $request, DisponibilitaColloquio $disponibilita)
    {
        return $this->riuscita($this->colloqui->update($request, $disponibilita));
    }

    public function destroy(Request $request, DisponibilitaColloquio $disponibilita)
    {
        return $this->riuscita($this->colloqui->destroy($request, $disponibilita));
    }

    public function esito(Request $request, PrenotazioneColloquio $prenotazione)
    {
        return $this->riuscita($this->colloqui->esito($request, $prenotazione));
    }

    public function materiali(Request $request)
    {
        return $this->pagine($this->materiali->index($request)['materiali'], Ricevimento::materiale(...));
    }

    public function condividi(Request $request)
    {
        return $this->riuscita($this->materiali->store($request));
    }

    public function elimina(Request $request, Materiale $materiale)
    {
        return $this->riuscita($this->materiali->destroy($request, $materiale));
    }
}
