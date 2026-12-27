<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Pratica;
use App\Models\Classe;
use App\Models\Modulo;
use App\Models\Richiesta;
use App\Services\Azioni\Richieste;
use Illuminate\Http\Request;

class RichiesteController extends ApiController
{
    public function __construct(private Richieste $azioni) {}

    private function mie(Request $request): array
    {
        $request->query->set('vista', 'mie');

        return $this->azioni->index($request);
    }

    public function index(Request $request)
    {
        return $this->pagine($this->mie($request)['richieste'], Pratica::riga(...));
    }

    public function moduli(Request $request)
    {
        // Le uscite con la classe si preparano dal sito, in Gite e autorizzazioni.
        return $this->lista($this->mie($request)['moduli']->where('codice', '!=', 'gita'), Pratica::modulo(...));
    }

    public function modulo(Request $request, Modulo $modulo)
    {
        return $this->dati(Pratica::daCompilare($this->azioni->modulo($request, $modulo)));
    }

    public function store(Request $request, Modulo $modulo)
    {
        return $this->riuscita($this->azioni->store($request, $modulo));
    }

    public function gestione(Request $request)
    {
        $request->query->set('vista', 'gestione');
        $d = $this->azioni->index($request);
        $this->consenti(! isset($d['gestisce']));

        return $this->pagine($d['richieste'], Pratica::riga(...));
    }

    public function insieme(Request $request)
    {
        return $this->riuscita($this->azioni->insieme($request));
    }

    public function show(Request $request, Richiesta $richiesta)
    {
        $d = $this->azioni->show($request, $richiesta);

        return $this->dati(Pratica::richiesta($d, $request->user(), $d['gestisce'] && $this->azioni->archiviabile($richiesta)));
    }

    public function decidi(Request $request, Richiesta $richiesta)
    {
        return $this->riuscita($this->azioni->decidi($request, $richiesta));
    }

    public function annulla(Request $request, Richiesta $richiesta)
    {
        return $this->riuscita($this->azioni->annulla($request, $richiesta));
    }

    public function archivia(Request $request, Richiesta $richiesta)
    {
        return $this->riuscita($this->azioni->archivia($request, $richiesta));
    }

    public function registra(Request $request, Richiesta $richiesta, Classe $classe)
    {
        return $this->riuscita($this->azioni->registra($request, $richiesta, $classe));
    }
}
