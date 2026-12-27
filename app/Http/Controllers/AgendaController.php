<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\EventoAgenda;
use App\Services\Azioni\Agenda;
use Illuminate\Http\Request;

class AgendaController extends Controller
{
    public function __construct(private Agenda $azioni) {}

    public function index(Request $request)
    {
        return view('agenda.index', $this->azioni->index($request));
    }

    /**
     * Compiti e verifiche: solo chi ha la materia assegnata in quella classe.
     * Comunicazioni: qualunque docente (o la dirigenza) su qualunque classe.
     */
    public function store(Request $request)
    {
        return $this->prosegui($this->azioni->store($request));
    }

    public function edit(Request $request, EventoAgenda $evento)
    {
        $this->azioni->proprio($request, $evento);

        return view('agenda.form', ['evento' => $evento]);
    }

    public function update(Request $request, EventoAgenda $evento)
    {
        return $this->prosegui($this->azioni->update($request, $evento));
    }

    public function destroy(Request $request, EventoAgenda $evento)
    {
        return $this->prosegui($this->azioni->destroy($request, $evento));
    }
}
