<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Sostituto;
use App\Models\AssenzaDocente;
use App\Models\SupplenzaOraria;
use App\Models\VariazioneOrario;
use App\Services\Azioni\SostituzioniGiorno;
use App\Services\Azioni\Supplenze;
use Illuminate\Http\Request;

class SostituzioniController extends ApiController
{
    public function __construct(private SostituzioniGiorno $azioni, private Supplenze $supplenze) {}

    public function assegnate(Request $request)
    {
        return $this->lista($this->azioni->assegnate($request->user()), Sostituto::assegnata(...));
    }

    public function index(Request $request)
    {
        return $this->dati(Sostituto::quadro($this->azioni->index($request)));
    }

    public function genera(Request $request)
    {
        return $this->riuscita($this->azioni->genera($request));
    }

    public function azzera(Request $request)
    {
        return $this->riuscita($this->azioni->azzera($request));
    }

    public function avvisa(Request $request)
    {
        return $this->riuscita($this->azioni->avvisa($request));
    }

    public function store(Request $request)
    {
        return $this->riuscita($this->azioni->store($request));
    }

    public function destroy(SupplenzaOraria $supplenza)
    {
        return $this->riuscita($this->azioni->destroy($supplenza));
    }

    public function riduci(Request $request)
    {
        return $this->riuscita($this->azioni->riduci($request));
    }

    public function ripristina(VariazioneOrario $variazione)
    {
        return $this->riuscita($this->azioni->ripristina($variazione));
    }

    public function assenze(Request $request)
    {
        return $this->dati(Sostituto::assenze($this->supplenze->index($request)));
    }

    public function assenza(Request $request)
    {
        return $this->riuscita($this->supplenze->assenza($request));
    }

    public function eliminaAssenza(AssenzaDocente $assenza)
    {
        return $this->riuscita($this->supplenze->eliminaAssenza($assenza));
    }
}
