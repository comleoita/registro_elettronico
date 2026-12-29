<?php

namespace App\Http\Controllers\Magazzino;

use App\Http\Controllers\Controller;
use App\Models\Magazzino\Affidamento;
use App\Models\Magazzino\Articolo;
use App\Models\Magazzino\Bene;
use App\Models\Magazzino\BeneAffidato;
use App\Models\Magazzino\RichiestaMateriale;
use Illuminate\Http\Request;

/** Prima pagina del magazzino e ricerca, anche con il lettore di codici. */
class PanoramicaController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->user()->gestisceMagazzino()) {
            return $this->mie($request);
        }
        $richieste = fn (string $stato) => RichiestaMateriale::where('stato', $stato)->withCount('righe')->oldest();
        $scorte = Articolo::inEsaurimento()->orderBy('nome');
        $cessati = Affidamento::aperti()->senzaServizio()->withCount(['righe as fuori' => fn ($q) => $q->whereNotNull('aperto_id')])->orderBy('persona');

        return view('magazzino.index', [
            'attesa' => $richieste('inviata')->limit(10)->get(), 'consegnare' => $richieste('approvata')->limit(10)->get(), 'scorte' => $scorte->limit(10)->get(), 'cessati' => $cessati->get(),
            'numeri' => [
                'Richieste da decidere' => [$richieste('inviata')->count(), route('magazzino.richieste.index', ['stato' => 'inviata'])],
                'Da consegnare' => [$richieste('approvata')->count(), route('magazzino.richieste.index', ['stato' => 'approvata'])],
                'Articoli sotto scorta' => [$scorte->count(), route('magazzino.articoli.index', ['mostra' => 'scorta'])],
                'Beni affidati' => [BeneAffidato::whereNotNull('aperto_id')->count(), route('magazzino.affidamenti.index')],
            ],
        ]);
    }

    public function mie(Request $request)
    {
        $u = $request->user();

        return view('magazzino.mie', [
            'richieste' => RichiestaMateriale::where('autore_id', $u->id)->with('righe.articolo')->latest('id')->paginate(15),
            'beni' => BeneAffidato::whereNotNull('aperto_id')->whereRelation('affidamento', 'user_id', $u->id)->with(['bene.aula', 'affidamento'])->orderBy('id')->get(),
        ]);
    }

    /** Un codice letto dalla pistola apre subito la scheda; il testo cerca fra materiale e beni. */
    public function cerca(Request $request)
    {
        $q = trim(mb_substr((string) $request->query('q'), 0, 200));
        if ($q === '') {
            return redirect()->route('magazzino.index');
        }
        // Dal codice QR arriva l'indirizzo della scheda: con la tastiera di un altro paese la pistola può scambiare barre e trattini.
        $bene = match (true) {
            (bool) preg_match('/magazzino\W+beni\W+(\d{1,9})\W*$/i', $q, $m) => Bene::find($m[1]),
            (bool) preg_match('/^B\W?0*(\d{1,9})$/i', $q, $m) => Bene::firstWhere('numero', $m[1]),
            default => null
        };
        if ($bene) {
            return redirect()->route('magazzino.beni.show', $bene);
        }
        if ($articolo = Articolo::firstWhere('codice_barre', $q)) {
            return redirect()->route('magazzino.articoli.show', $articolo);
        }
        if (Bene::where('seriale', $q)->count() === 1) {
            return redirect()->route('magazzino.beni.show', Bene::firstWhere('seriale', $q));
        }

        return view('magazzino.cerca', ['q' => $q, 'articoli' => Articolo::cerca($q)->orderBy('nome')->limit(50)->get(), 'beni' => Bene::cerca($q)->with(['aula', 'aperto.affidamento'])->orderBy('numero')->limit(50)->get()]);
    }
}
