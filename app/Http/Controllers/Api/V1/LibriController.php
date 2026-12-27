<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\Risorse\Libreria;
use App\Services\LibriDiTesto;
use Illuminate\Http\Request;

class LibriController extends ApiController
{
    public function index(Request $request, LibriDiTesto $libri)
    {
        return $this->lista($libri->perFamiglia($request->user()), Libreria::studente(...));
    }
}
