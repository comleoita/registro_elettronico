<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\GiornoClasse;
use App\Models\Alunno;
use App\Models\Classe;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\Nota;
use App\Services\Azioni\Registro;
use App\Services\ModuliFamiglie;
use Illuminate\Http\Request;

class RegistroController extends ApiController
{
    public function __construct(private Registro $azioni) {}

    public function index(Request $request)
    {
        $d = $this->azioni->index($request);

        return $this->dati(['mie' => self::tutte($d['mie'], GiornoClasse::voce(...)), 'altre' => self::tutte($d['altre'], GiornoClasse::voce(...))]);
    }

    public function show(Request $request, Classe $classe, ModuliFamiglie $moduli)
    {
        $d = $this->azioni->show($request, $classe);

        return $this->dati(GiornoClasse::registro($d, $request->user(), $d['dettagli'] && ! $d['chiusura'] ? $moduli->registro($classe, $d['data'], $d['alunni'])['permessi'] : collect()));
    }

    public function studente(Request $request, Classe $classe, Alunno $alunno)
    {
        return $this->dati(GiornoClasse::scheda($this->azioni->studente($request, $classe, $alunno)));
    }

    public function firma(Request $request, Classe $classe)
    {
        return $this->riuscita($this->azioni->firma($request, $classe));
    }

    public function correggiLezione(Request $request, Lezione $lezione)
    {
        return $this->riuscita($this->azioni->correggiLezione($request, $lezione));
    }

    public function eliminaLezione(Request $request, Lezione $lezione)
    {
        return $this->riuscita($this->azioni->eliminaLezione($request, $lezione));
    }

    public function presenza(Request $request, Classe $classe)
    {
        return $this->riuscita($this->azioni->presenza($request, $classe));
    }

    public function presenzaOra(Request $request, Classe $classe)
    {
        return $this->riuscita($this->azioni->presenzaOra($request, $classe));
    }

    public function giustifica(Request $request, EventoPresenza $evento)
    {
        return $this->riuscita($this->azioni->giustifica($request, $evento));
    }

    public function nota(Request $request, Classe $classe)
    {
        return $this->riuscita($this->azioni->nota($request, $classe));
    }

    public function annullaNota(Request $request, Nota $nota)
    {
        return $this->riuscita($this->azioni->annullaNota($request, $nota));
    }

    public function riepilogo(Request $request, Classe $classe)
    {
        return $this->dati(GiornoClasse::riepilogo($this->azioni->argomenti($request, $classe)));
    }

    public function argomenti(Request $request, Classe $classe)
    {
        return $this->pagine($this->azioni->argomenti($request, $classe)['lezioni'], GiornoClasse::argomento(...));
    }
}
