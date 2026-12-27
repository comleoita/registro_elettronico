<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Iniziativa;
use App\Models\Autorizzazione;
use App\Services\Azioni\Autorizzazioni;
use Illuminate\Http\Request;

class AutorizzazioniController extends ApiController
{
    public function __construct(private Autorizzazioni $azioni) {}

    public function famiglia(Request $request)
    {
        return $this->pagine($this->azioni->index($request)['autorizzazioni'], Iniziativa::perFamiglia(...));
    }

    public function show(Request $request, Autorizzazione $autorizzazione)
    {
        return $this->dati(Iniziativa::famiglia($this->azioni->show($request, $autorizzazione), $request->user()));
    }

    public function rispondi(Request $request, Autorizzazione $autorizzazione)
    {
        return $this->riuscita($this->azioni->rispondi($request, $autorizzazione));
    }

    public function personale(Request $request)
    {
        return $this->pagine($this->azioni->index($request)['autorizzazioni'], fn ($a) => Iniziativa::perPersonale($a, $request->user()));
    }

    public function mostra(Request $request, Autorizzazione $autorizzazione)
    {
        return $this->dati(Iniziativa::personale($this->azioni->show($request, $autorizzazione)));
    }

    public function decidi(Request $request, Autorizzazione $autorizzazione)
    {
        return $this->riuscita($this->azioni->decidi($request, $autorizzazione));
    }
}
