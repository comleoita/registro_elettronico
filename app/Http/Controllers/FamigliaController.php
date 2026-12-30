<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\DisponibilitaColloquio;
use App\Models\EventoPresenza;
use App\Models\PrenotazioneColloquio;
use App\Services\Azioni\Famiglia;
use Illuminate\Http\Request;

class FamigliaController extends Controller
{
    public function __construct(private Famiglia $azioni) {}

    public const SEZIONI = Famiglia::SEZIONI;

    public function show(Request $request, Alunno $alunno, string $sezione = 'voti')
    {
        return view("famiglia.$sezione", $this->azioni->sezione($request, $alunno, $sezione) + ['sezioni' => self::SEZIONI]);
    }

    public function giustifica(Request $request, EventoPresenza $evento)
    {
        return $this->prosegui($this->azioni->giustifica($request, $evento));
    }

    public function conferma(Request $request, Alunno $alunno)
    {
        return $this->prosegui($this->azioni->confermaLettura($request, $alunno));
    }

    public function prenota(Request $request, Alunno $alunno, DisponibilitaColloquio $disponibilita)
    {
        return $this->prosegui($this->azioni->prenota($request, $alunno, $disponibilita));
    }

    public function disdici(Request $request, PrenotazioneColloquio $prenotazione)
    {
        return $this->prosegui($this->azioni->disdici($request, $prenotazione));
    }
}
