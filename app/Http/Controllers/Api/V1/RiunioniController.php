<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Seduta;
use App\Models\Riunione;
use App\Models\Votazione;
use App\Services\Azioni\RiunioniUtente;
use App\Services\Azioni\Votazioni;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RiunioniController extends ApiController
{
    public function __construct(private RiunioniUtente $azioni) {}

    public function index(Request $request)
    {
        return $this->pagine($this->azioni->elenco($request)->paginate(25), Seduta::riga(...));
    }

    public function show(Request $request, Riunione $riunione)
    {
        return $this->dati(Seduta::riunione($riunione, $this->azioni->apri($riunione, $request->user()), $request->user()));
    }

    public function daFirmare(Request $request)
    {
        return $this->lista(Riunione::daFirmare($request->user()), fn ($r) => Seduta::daFirmare($r, $request->user()));
    }

    public function firma(Request $request)
    {
        // La firma con la password resta nella pagina: un'app non deve mai chiederla.
        $request->validate(['firma' => ['required', Rule::in(['grafica', 'presa_visione'])]], ['firma.in' => 'La firma confermata con la password si fa solo dal sito del registro.']);

        return $this->riuscita($this->azioni->firma($request));
    }

    public function vota(Request $request, Votazione $votazione, Votazioni $votazioni)
    {
        $this->consenti($votazione->riunione->vede($request->user()));
        abort_if($votazione->segreta, 409, 'Il voto segreto si esprime solo dal sito del registro.');

        return $this->riuscita($votazioni->vota($request, $votazione));
    }
}
