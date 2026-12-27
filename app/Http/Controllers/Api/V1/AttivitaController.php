<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Extra;
use App\Models\Attivita;
use App\Models\Incontro;
use App\Services\Azioni\AttivitaExtra;
use Illuminate\Http\Request;

class AttivitaController extends ApiController
{
    public function __construct(private AttivitaExtra $azioni) {}

    public function famiglia(Request $request)
    {
        return $this->lista($this->azioni->index($request)['alunni'], Extra::studente(...));
    }

    public function index(Request $request)
    {
        return $this->lista($this->azioni->index($request)['attivita'], Extra::riga(...));
    }

    public function show(Request $request, Attivita $attivita)
    {
        return $this->dati(Extra::scheda($this->azioni->scheda($request, $attivita)));
    }

    public function incontro(Request $request, Incontro $incontro)
    {
        return $this->dati(Extra::appello($this->azioni->incontro($request, $incontro)));
    }

    public function presenze(Request $request, Incontro $incontro)
    {
        return $this->riuscita($this->azioni->presenze($request, $incontro));
    }
}
