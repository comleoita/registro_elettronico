<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Valutazioni;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Voto;
use App\Services\Azioni\Voti;
use Illuminate\Http\Request;

class VotiController extends ApiController
{
    public function __construct(private Voti $azioni) {}

    public function index(Request $request)
    {
        $d = $this->azioni->index($request);

        return $this->dati(['cattedre' => self::tutte($d['cattedre'], Valutazioni::cattedra(...)), 'classi' => self::tutte($d['classi'], Valutazioni::classe(...))]);
    }

    public function show(Request $request, Cattedra $cattedra)
    {
        return $this->dati(Valutazioni::griglia($this->azioni->show($request, $cattedra), $request->user()));
    }

    public function store(Request $request, Cattedra $cattedra)
    {
        return $this->riuscita($this->azioni->store($request, $cattedra));
    }

    public function update(Request $request, Voto $voto)
    {
        return $this->riuscita($this->azioni->update($request, $voto));
    }

    public function destroy(Request $request, Voto $voto)
    {
        return $this->riuscita($this->azioni->destroy($request, $voto));
    }

    public function classe(Request $request, Classe $classe)
    {
        return $this->dati(Valutazioni::quadro($this->azioni->classe($request, $classe)));
    }
}
