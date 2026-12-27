<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Impegno;
use App\Models\EventoAgenda;
use App\Models\GruppoClasse;
use App\Services\Azioni\Agenda;
use Illuminate\Http\Request;

class AgendaController extends ApiController
{
    public function __construct(private Agenda $azioni) {}

    public function index(Request $request)
    {
        return $this->lista($this->azioni->index($request)['eventi']->flatten(1), fn ($e) => Impegno::evento($e, $request->user()));
    }

    public function scelte(Request $request)
    {
        $d = $this->azioni->index($request);
        $scrive = $request->user()->insegnante() || $request->user()->dirigenza();

        return $this->dati(['cattedre' => Impegno::voci($d['cattedre']->mapWithKeys(fn ($c) => [$c->id => $c->classe->nome.' - '.$c->materia_gruppo])), 'classi' => $scrive ? Impegno::voci(GruppoClasse::opzioni($d['classi'])) : []]);
    }

    public function store(Request $request)
    {
        return $this->riuscita($this->azioni->store($request));
    }

    public function update(Request $request, EventoAgenda $evento)
    {
        return $this->riuscita($this->azioni->update($request, $evento));
    }

    public function destroy(Request $request, EventoAgenda $evento)
    {
        return $this->riuscita($this->azioni->destroy($request, $evento));
    }
}
