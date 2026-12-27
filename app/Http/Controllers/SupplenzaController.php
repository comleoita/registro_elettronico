<?php

namespace App\Http\Controllers;

use App\Models\AssenzaDocente;
use App\Services\Azioni\Supplenze;
use Illuminate\Http\Request;

/** Assenze dei docenti e supplenze lunghe su cattedra; le ore di ogni giorno si coprono nel pannello Sostituzioni. */
class SupplenzaController extends Controller
{
    public function __construct(private Supplenze $azioni) {}

    public function index(Request $request)
    {
        return view('supplenze.index', $this->azioni->index($request));
    }

    public function assenza(Request $request)
    {
        return $this->prosegui($this->azioni->assenza($request));
    }

    public function eliminaAssenza(AssenzaDocente $assenza)
    {
        return $this->prosegui($this->azioni->eliminaAssenza($assenza));
    }
}
