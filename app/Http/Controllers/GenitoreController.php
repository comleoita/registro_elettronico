<?php

namespace App\Http\Controllers;

use App\Models\Genitore;
use App\Services\EsportaTabella;
use Illuminate\Http\Request;

class GenitoreController extends Controller
{
    public function index(Request $request)
    {
        return view('genitori.index', ['genitori' => Genitore::with(['alunni.iscrizioneCorrente.classe', 'user'])->cerca($request->query('q'))->orderBy('cognome')->orderBy('nome')->paginate(25)->withQueryString()]);
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Elenco genitori', ['Cognome', 'Nome', 'Codice fiscale', 'Email', 'Telefono', 'Studenti'],
            Genitore::with('alunni')->cerca($request->query('q'))->orderBy('cognome')->orderBy('nome')->get()
                ->map(fn ($g) => [$g->cognome, $g->nome, $g->codice_fiscale, $g->email, $g->telefono, $g->alunni->pluck('nominativo')->join(', ')]));
    }

    public function update(Request $request, Genitore $genitore)
    {
        $genitore->update($request->validate(['cognome' => 'required|string|max:80', 'nome' => 'required|string|max:80', 'email' => 'nullable|email|max:255', 'telefono' => 'nullable|string|max:30']));

        return $this->fatto('Genitore aggiornato.');
    }
}
