<?php

namespace App\Http\Controllers;

use App\Models\Genitore;
use App\Services\EsportaTabella;
use App\Services\SchedePersone;
use App\Support\CodiceFiscale;
use Illuminate\Http\Request;

class GenitoreController extends Controller
{
    public function index(Request $request)
    {
        return view('genitori.index', ['genitori' => Genitore::with(['alunni.iscrizioneCorrente.classe', 'user'])->cerca($request->query('q'))->orderBy('cognome')->orderBy('nome')->paginate(25)->withQueryString()]);
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Elenco genitori', ['Cognome', 'Nome', 'Codice fiscale', 'Email', 'Telefono', 'Cellulare', 'Studenti'],
            Genitore::with('alunni')->cerca($request->query('q'))->orderBy('cognome')->orderBy('nome')->get()
                ->map(fn ($g) => [$g->cognome, $g->nome, $g->codice_fiscale, $g->email, $g->telefono, $g->cellulare, $g->alunni->pluck('nominativo')->join(', ')]));
    }

    public function update(Request $request, Genitore $genitore, SchedePersone $schede)
    {
        $request->merge(['codice_fiscale' => CodiceFiscale::pulito($request->codice_fiscale)]);
        $schede->aggiorna($request->user(), $genitore, $request->validate(SchedePersone::regole($genitore)));

        return $this->fatto('Genitore aggiornato.');
    }
}
