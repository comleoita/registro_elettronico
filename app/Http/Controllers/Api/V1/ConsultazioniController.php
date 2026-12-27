<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Questionario;
use App\Models\Consultazione;
use App\Services\Azioni\Consultazioni;
use Illuminate\Http\Request;

class ConsultazioniController extends ApiController
{
    public function __construct(private Consultazioni $azioni) {}

    public function index(Request $request)
    {
        $d = $this->azioni->index($request);

        return $this->lista($d['ricevute'], fn ($c) => Questionario::riga($c, $d['daFare']->contains($c->id)));
    }

    public function gestite(Request $request)
    {
        $d = $this->azioni->index($request);

        return $this->pagine($d['gestite'], fn ($c) => Questionario::riga($c, $d['daFare']->contains($c->id)));
    }

    public function show(Request $request, Consultazione $consultazione)
    {
        return $this->dati(Questionario::completa($this->azioni->show($request, $consultazione)));
    }

    public function rispondi(Request $request, Consultazione $consultazione)
    {
        return $this->riuscita($this->azioni->rispondi($request, $consultazione));
    }
}
