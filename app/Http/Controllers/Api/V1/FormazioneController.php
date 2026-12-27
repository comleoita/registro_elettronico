<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Lavoro;
use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Fsl\Percorso;
use App\Services\Azioni\Formazione;
use Illuminate\Http\Request;

class FormazioneController extends ApiController
{
    public function __construct(private Formazione $azioni) {}

    public function studente(Request $request, Alunno $alunno)
    {
        return $this->dati(Lavoro::studente($this->azioni->studente($request, $alunno)));
    }

    public function classi(Request $request)
    {
        return $this->lista($this->azioni->classi($request), Lavoro::classeRiga(...));
    }

    public function classe(Request $request, Classe $classe)
    {
        return $this->lista($this->azioni->classe($request, $classe), Lavoro::riga(...));
    }

    public function ore(Request $request, Classe $classe)
    {
        return $this->riuscita($this->azioni->oreClasse($request, $classe));
    }

    public function giornata(Request $request, Percorso $percorso)
    {
        return $this->riuscita($this->azioni->giornata($request, $percorso));
    }

    public function convalida(Request $request, Percorso $percorso)
    {
        return $this->riuscita($this->azioni->convalida($request, $percorso));
    }
}
