<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Comunicazione;
use App\Services\Azioni\Avvisi;
use Illuminate\Http\Request;

class AvvisiController extends ApiController
{
    public function __construct(private Avvisi $azioni) {}

    public function index(Request $request)
    {
        return $this->pagine($this->azioni->index($request)['avvisi'], Comunicazione::avviso(...));
    }

    public function letti(Request $request)
    {
        return $this->riuscita($this->azioni->letti($request));
    }
}
