<?php

namespace App\Http\Controllers;

use App\Models\DisponibilitaColloquio;
use App\Models\PrenotazioneColloquio;
use App\Services\Azioni\Colloqui;
use Illuminate\Http\Request;

class ColloquioController extends Controller
{
    public function __construct(private Colloqui $azioni) {}

    public function index(Request $request)
    {
        return view('colloqui.index', $this->azioni->index($request));
    }

    public function store(Request $request)
    {
        return $this->prosegui($this->azioni->store($request));
    }

    public function update(Request $request, DisponibilitaColloquio $disponibilita)
    {
        return $this->prosegui($this->azioni->update($request, $disponibilita));
    }

    public function destroy(Request $request, DisponibilitaColloquio $disponibilita)
    {
        return $this->prosegui($this->azioni->destroy($request, $disponibilita));
    }

    public function esito(Request $request, PrenotazioneColloquio $prenotazione)
    {
        return $this->prosegui($this->azioni->esito($request, $prenotazione));
    }
}
