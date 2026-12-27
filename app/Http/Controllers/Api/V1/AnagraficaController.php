<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Scheda;
use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Docente;
use App\Services\Azioni\Anagrafica;
use Illuminate\Http\Request;

class AnagraficaController extends ApiController
{
    public function __construct(private Anagrafica $azioni) {}

    public function alunni(Request $request)
    {
        return $this->pagine($this->azioni->alunni($request)->paginate(25), Scheda::rigaAlunno(...));
    }

    public function alunno(Request $request, Alunno $alunno)
    {
        return $this->dati(Scheda::schedaAlunno($this->azioni->alunno($request, $alunno), $request->user()->gestione()));
    }

    public function docenti(Request $request)
    {
        return $this->pagine($this->azioni->docenti($request)->paginate(25), Scheda::rigaDocente(...));
    }

    public function docente(Docente $docente)
    {
        return $this->dati(Scheda::docente($this->azioni->docente($docente)));
    }

    public function classi(Request $request)
    {
        return $this->lista($this->azioni->classi($request), Scheda::rigaClasse(...));
    }

    public function classe(Request $request, Classe $classe)
    {
        return $this->dati(Scheda::schedaClasse($this->azioni->classe($request, $classe)));
    }
}
