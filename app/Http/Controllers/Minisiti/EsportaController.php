<?php

namespace App\Http\Controllers\Minisiti;

use App\Http\Controllers\Sito\Concerns\ScaricaEsportazione;
use App\Models\Sito\Minisito;
use App\Services\EsportaSito;
use Illuminate\Http\Request;

/** Copia di un solo minisito da scaricare: la prende chi lo amministra. */
class EsportaController extends BaseController
{
    use ScaricaEsportazione;

    public function index(Request $request, Minisito $minisito, EsportaSito $esporta)
    {
        $this->amministra($request, $minisito);

        return view('minisiti.gestione.esporta', ['m' => $minisito, 'conteggi' => $esporta->conteggi($minisito)]);
    }

    public function scarica(Request $request, Minisito $minisito, EsportaSito $esporta, string $formato)
    {
        $this->amministra($request, $minisito);

        return $this->copia($request, $esporta, $formato, $minisito);
    }
}
