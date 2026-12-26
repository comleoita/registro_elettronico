<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\Classe;
use Illuminate\Http\Request;

/** Fascicoli riservati di tutti gli studenti, per la dirigenza e il responsabile BES. */
class FascicoloController extends Controller
{
    private function autorizza(Request $request): void
    {
        $this->consenti($request->user()->dirigenza() || $request->user()->responsabileBes());
    }

    public function index(Request $request)
    {
        $this->autorizza($request);
        $q = trim((string) $request->query('q'));
        $mancanti = $request->boolean('mancanti');
        $alunni = Alunno::with('iscrizioneCorrente.classe')->withCount('documenti')->withExists([
            'documenti as ha_pei' => fn ($d) => $d->where('tipo', 'PEI'), 'documenti as ha_pdp' => fn ($d) => $d->where('tipo', 'PDP'),
        ])->whereHas('iscrizioneCorrente', fn ($i) => $i->whereNull('al')->when($request->integer('classe'), fn ($w, $id) => $w->where('classe_id', $id)))
            ->cerca($q)
            // Senza ricerca si mostrano solo gli studenti con una segnalazione o con documenti.
            ->when($q === '' || $mancanti, fn ($w) => $w->where(fn ($x) => $x->whereNotNull('bes')->when(! $mancanti, fn ($y) => $y->orWhereHas('documenti'))))
            ->when($mancanti, fn ($w) => $w->where(fn ($x) => $x
                ->where(fn ($y) => $y->where('bes', 'L104')->whereDoesntHave('documenti', fn ($d) => $d->where('tipo', 'PEI')))
                ->orWhere(fn ($y) => $y->whereIn('bes', ['DSA', 'BES'])->whereDoesntHave('documenti', fn ($d) => $d->where('tipo', 'PDP')))))
            ->orderBy('cognome')->orderBy('nome')->paginate(30)->withQueryString();

        return view('documenti.fascicoli', ['alunni' => $alunni, 'classi' => Classe::correnti()->get()]);
    }

    public function show(Request $request, Alunno $alunno)
    {
        $this->autorizza($request);
        $alunno->load(['documenti.allegati', 'documenti.protocolli', 'documenti.autore', 'iscrizioneCorrente.classe']);

        return view('documenti.fascicolo-alunno', ['alunno' => $alunno]);
    }

    /** Titolo e visibilità di un documento già caricato. */
    public function update(Request $request, Alunno $alunno, int $documento)
    {
        $doc = $alunno->documenti()->findOrFail($documento);
        $this->consenti($request->user()->gestisceFascicolo($alunno));
        $doc->update(['titolo' => $request->validate(['titolo' => 'required|string|max:160'])['titolo'], 'visibile_famiglia' => $request->boolean('visibile_famiglia'),
            'riservato' => in_array($doc->tipo, $doc::SEMPRE_RISERVATI, true) || $request->boolean('riservato')]);

        return $this->fatto('Documento aggiornato.');
    }
}
