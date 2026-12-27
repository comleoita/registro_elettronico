<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Comunicazione;
use App\Models\Circolare;
use App\Services\Azioni\Circolari;
use Illuminate\Http\Request;

class CircolariController extends ApiController
{
    public function __construct(private Circolari $azioni) {}

    public function index(Request $request)
    {
        $request->query->set('vista', 'ricevute');

        return $this->pagine($this->azioni->index($request)['circolari'], Comunicazione::ricevuta(...));
    }

    public function gestite(Request $request)
    {
        $request->query->set('vista', 'gestite');

        return $this->pagine($this->azioni->index($request)['circolari'], Comunicazione::gestita(...));
    }

    public function destinatari(Request $request)
    {
        return $this->dati(Comunicazione::destinatari($this->azioni->opzioni($request)));
    }

    public function show(Request $request, Circolare $circolare)
    {
        return $this->dati(Comunicazione::circolare($this->azioni->show($request, $circolare)));
    }

    public function letture(Request $request, Circolare $circolare)
    {
        $d = $this->azioni->show($request, $circolare);
        $this->consenti($d['gestibile']);

        return $this->pagine($d['destinatari'], Comunicazione::lettore(...));
    }

    public function rispondi(Request $request, Circolare $circolare)
    {
        return $this->riuscita($this->azioni->rispondi($request, $circolare));
    }

    public function store(Request $request)
    {
        return $this->riuscita($this->azioni->store($request));
    }

    public function pubblica(Request $request, Circolare $circolare)
    {
        return $this->riuscita($this->azioni->pubblica($request, $circolare));
    }
}
