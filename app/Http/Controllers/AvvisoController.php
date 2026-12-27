<?php

namespace App\Http\Controllers;

use App\Models\Avviso;
use App\Models\Classe;
use App\Services\Azioni\Avvisi;
use Illuminate\Http\Request;

class AvvisoController extends Controller
{
    public function __construct(private Avvisi $azioni) {}

    public function index(Request $request)
    {
        return view('avvisi.index', $this->azioni->index($request));
    }

    /** L'indirizzo salvato è sempre interno: vedi Collegamento::relativo. */
    public function apri(Request $request, Avviso $avviso)
    {
        $this->consenti($avviso->user_id === $request->user()->id);
        if (! $avviso->letto_il) {
            $avviso->update(['letto_il' => now()]);
        }

        return $avviso->url ? redirect(url($avviso->url)) : redirect()->route('avvisi.index', ['vista' => 'tutti']);
    }

    public function letti(Request $request)
    {
        return $this->prosegui($this->azioni->letti($request));
    }

    /** Agenda della classe per chi riceve l'avviso: il genitore va alla pagina del figlio che la frequenta. */
    public function agenda(Request $request, Classe $classe)
    {
        $alunno = $request->user()->alunniSeguiti()->first(fn ($a) => $a->classe?->is($classe));
        $this->consenti($alunno !== null);

        return redirect()->route('famiglia.show', [$alunno, 'agenda']);
    }
}
