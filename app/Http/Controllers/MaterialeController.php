<?php

namespace App\Http\Controllers;

use App\Models\Materiale;
use App\Services\Azioni\Materiali;
use Illuminate\Http\Request;

class MaterialeController extends Controller
{
    public function __construct(private Materiali $azioni) {}

    public function index(Request $request)
    {
        return view('materiali.index', $this->azioni->index($request));
    }

    public function store(Request $request)
    {
        return $this->prosegui($this->azioni->store($request));
    }

    public function destroy(Request $request, Materiale $materiale)
    {
        return $this->prosegui($this->azioni->destroy($request, $materiale));
    }
}
