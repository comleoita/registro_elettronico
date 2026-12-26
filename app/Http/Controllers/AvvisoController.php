<?php

namespace App\Http\Controllers;

use App\Models\Avviso;
use App\Models\Classe;
use Illuminate\Http\Request;

class AvvisoController extends Controller
{
    public function index(Request $request)
    {
        $vista = $request->query('vista') === 'tutti' ? 'tutti' : 'nuovi';

        return view('avvisi.index', ['vista' => $vista, 'avvisi' => Avviso::where('user_id', $request->user()->id)->when($vista === 'nuovi', fn ($q) => $q->whereNull('letto_il'))->orderByDesc('id')->paginate(30)->withQueryString()]);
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
        $dati = $request->validate(['avvisi' => 'nullable|array|max:100', 'avvisi.*' => 'integer']);
        Avviso::where('user_id', $request->user()->id)->whereNull('letto_il')->when(isset($dati['avvisi']), fn ($q) => $q->whereIn('id', $dati['avvisi']))->update(['letto_il' => now()]);

        return $this->fatto(isset($dati['avvisi']) ? 'Avviso segnato come letto.' : 'Avvisi segnati come letti.');
    }

    /** Agenda della classe per chi riceve l'avviso: il genitore va alla pagina del figlio che la frequenta. */
    public function agenda(Request $request, Classe $classe)
    {
        $alunno = $request->user()->alunniSeguiti()->first(fn ($a) => $a->classe?->is($classe));
        $this->consenti($alunno !== null);

        return redirect()->route('famiglia.show', [$alunno, 'agenda']);
    }
}
