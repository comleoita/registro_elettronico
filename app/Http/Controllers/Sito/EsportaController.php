<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sito\Concerns\ScaricaEsportazione;
use App\Services\EsportaSito;
use App\Services\Sito;
use Illuminate\Http\Request;

/** Copia del sito da scaricare e indirizzi che altri programmi possono leggere. */
class EsportaController extends Controller
{
    use ScaricaEsportazione;

    public function index(EsportaSito $esporta, Sito $sito)
    {
        return view('sito.gestione.esporta', ['conteggi' => $esporta->conteggi(), 'attivo' => $sito->attivo()]);
    }

    public function scarica(Request $request, EsportaSito $esporta, string $formato)
    {
        return $this->copia($request, $esporta, $formato);
    }
}
