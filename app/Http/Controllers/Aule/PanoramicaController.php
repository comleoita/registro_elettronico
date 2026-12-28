<?php

namespace App\Http\Controllers\Aule;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Classe;

/** Pagina iniziale del modulo: che cosa si può fare e a che punto si è. */
class PanoramicaController extends Controller
{
    public function __invoke()
    {
        $classi = Classe::correnti()->get();

        return view('aule.index', ['numeri' => ['Aule' => Aula::where('attiva', true)->where('tipo', 'aula')->count(), 'Classi' => $classi->count(), 'Classi senza aula' => $classi->whereNull('aula_id')->count()]]);
    }
}
