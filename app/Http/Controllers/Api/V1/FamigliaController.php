<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Studente;
use App\Models\Alunno;
use App\Models\DisponibilitaColloquio;
use App\Models\EventoPresenza;
use App\Models\PrenotazioneColloquio;
use App\Services\Azioni\Famiglia;
use App\Services\ModuliFamiglie;
use Illuminate\Http\Request;

class FamigliaController extends ApiController
{
    public function __construct(private Famiglia $azioni) {}

    public function voti(Request $request, Alunno $alunno)
    {
        $d = $this->azioni->sezione($request, $alunno, 'voti');

        return $this->lista($d['periodi'], fn ($p) => Studente::votiPeriodo($p, $d['classe']));
    }

    public function assenze(Request $request, Alunno $alunno, ModuliFamiglie $moduli)
    {
        return $this->dati(Studente::assenze($this->azioni->sezione($request, $alunno, 'assenze'), $moduli->deroghe($alunno)));
    }

    public function giustifica(Request $request, EventoPresenza $evento)
    {
        return $this->riuscita($this->azioni->giustifica($request, $evento));
    }

    public function agenda(Request $request, Alunno $alunno)
    {
        return $this->lista($this->azioni->sezione($request, $alunno, 'agenda')['eventi']->flatten(1), Studente::evento(...));
    }

    public function lezioni(Request $request, Alunno $alunno)
    {
        return $this->pagine($this->azioni->sezione($request, $alunno, 'lezioni')['lezioni'], Studente::lezione(...));
    }

    public function sostegno(Request $request, Alunno $alunno)
    {
        return $this->lista($this->azioni->sezione($request, $alunno, 'lezioni')['attivita'], Studente::sostegno(...));
    }

    public function note(Request $request, Alunno $alunno)
    {
        return $this->dati(Studente::note($this->azioni->sezione($request, $alunno, 'note')));
    }

    public function materiali(Request $request, Alunno $alunno)
    {
        return $this->lista($this->azioni->sezione($request, $alunno, 'materiali')['materiali'], Studente::materiale(...));
    }

    public function documenti(Request $request, Alunno $alunno)
    {
        return $this->dati(Studente::documenti($this->azioni->sezione($request, $alunno, 'documenti')));
    }

    public function scrutini(Request $request, Alunno $alunno)
    {
        return $this->lista($this->azioni->sezione($request, $alunno, 'scrutini')['letture'], fn ($x) => Studente::scrutinio($x, $alunno));
    }

    public function conferma(Request $request, Alunno $alunno)
    {
        return $this->riuscita($this->azioni->confermaLettura($request, $alunno));
    }

    public function colloqui(Request $request, Alunno $alunno)
    {
        return $this->dati(Studente::colloqui($this->azioni->sezione($request, $alunno, 'colloqui'), $request->user()));
    }

    public function prenota(Request $request, Alunno $alunno, DisponibilitaColloquio $disponibilita)
    {
        return $this->riuscita($this->azioni->prenota($request, $alunno, $disponibilita));
    }

    public function disdici(Request $request, PrenotazioneColloquio $prenotazione)
    {
        return $this->riuscita($this->azioni->disdici($request, $prenotazione));
    }
}
