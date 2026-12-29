<?php

namespace App\Http\Controllers\Magazzino;

use App\Http\Controllers\Controller;
use App\Models\Magazzino\Articolo;
use App\Models\Magazzino\Movimento;
use App\Services\EsportaTabella;
use App\Services\Magazzino;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Materiale di consumo: articoli, carichi, scarichi, conteggi e giornale dei movimenti. */
class ArticoliController extends Controller
{
    /** Un PDF più lungo sarebbe lento da creare e inutile da stampare. */
    private const RIGHE_PDF = 1500;

    public function __construct(private Magazzino $magazzino) {}

    private function elenco(Request $request)
    {
        return Articolo::cerca($request->query('q'))->when($request->query('categoria'), fn ($q, $c) => $q->where('categoria', $c))
            ->when($request->query('mostra') === 'scorta', fn ($q) => $q->inEsaurimento())->where('attivo', $request->query('mostra') !== 'dismessi')->orderBy('nome')->orderBy('id');
    }

    private static function categorie()
    {
        return Articolo::whereNotNull('categoria')->distinct()->orderBy('categoria')->pluck('categoria', 'categoria');
    }

    public function index(Request $request)
    {
        return view('magazzino.articoli', ['articoli' => $this->elenco($request)->paginate(50)->withQueryString(), 'categorie' => self::categorie()]);
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Materiale di consumo', ['Articolo', 'Categoria', 'Giacenza', 'Unità', 'Scorta minima', 'Posto', 'Codice a barre'],
            $this->elenco($request)->get()->map(fn ($a) => [$a->nome, $a->categoria, $a->giacenza, $a->unita, $a->scorta_minima, $a->posto, $a->codice_barre]));
    }

    public function show(Articolo $articolo)
    {
        return view('magazzino.articolo', [
            'a' => $articolo, 'categorie' => self::categorie(), 'eliminabile' => ! $articolo->movimenti()->exists() && ! $articolo->righe()->exists(),
            'movimenti' => $articolo->movimenti()->with('annullato')->latest('id')->paginate(30),
        ]);
    }

    private function dati(Request $request, ?Articolo $a = null): array
    {
        $d = $request->validate([
            'nome' => 'required|string|max:150', 'categoria' => 'nullable|string|max:60', 'unita' => 'required|string|max:30', 'scorta_minima' => 'nullable|integer|between:0,'.Magazzino::MASSIMO,
            'posto' => 'nullable|string|max:100', 'codice_barre' => ['nullable', 'string', 'max:64', Rule::unique('magazzino_articoli')->ignore($a?->id)],
        ], ['codice_barre.unique' => 'Un altro articolo ha già questo codice a barre.']);

        return ['scorta_minima' => $d['scorta_minima'] ?? 0, 'richiedibile' => $request->boolean('richiedibile')] + $d;
    }

    public function store(Request $request)
    {
        $dati = $this->dati($request);
        $iniziale = $request->validate(['iniziale' => 'nullable|integer|between:0,'.Magazzino::MASSIMO])['iniziale'] ?? 0;
        $a = DB::transaction(function () use ($dati, $iniziale) {
            $a = Articolo::create($dati);
            if ($iniziale) {
                $this->magazzino->muovi($a, 'carico', (int) $iniziale, ['motivo' => 'Quantità iniziale']);
            }

            return $a;
        });

        return $this->fatto('Articolo aggiunto.', 'magazzino.articoli.show', $a);
    }

    public function update(Request $request, Articolo $articolo)
    {
        $sotto = $articolo->sottoScorta();
        $articolo->update($this->dati($request, $articolo) + ['attivo' => $request->boolean('attivo')]);
        // Cambiando la scorta minima l'avviso può non servire più, o servire adesso.
        $this->magazzino->controllaScorta($articolo, $sotto ? -1 : $articolo->scorta_minima);

        return $this->fatto('Articolo aggiornato.');
    }

    public function destroy(Articolo $articolo)
    {
        if ($articolo->movimenti()->exists() || $articolo->righe()->exists()) {
            return back()->withErrors('L\'articolo ha già dei movimenti o delle richieste: non si elimina. Puoi segnarlo come non più in uso.');
        }
        $articolo->delete();

        return $this->fatto('Articolo eliminato.', 'magazzino.articoli.index');
    }

    public function carico(Request $request, Articolo $articolo)
    {
        $d = $request->validate(['quantita' => 'required|integer|between:1,'.Magazzino::MASSIMO, 'fornitore' => 'nullable|string|max:150', 'documento' => 'nullable|string|max:100', 'prezzo' => 'nullable|numeric|between:0,999999', 'motivo' => 'nullable|string|max:200']);
        $m = $this->magazzino->muovi($articolo, 'carico', (int) $d['quantita'], array_diff_key($d, ['quantita' => 1]));

        return $this->fatto("Carico registrato: ora sono {$m->saldo} ({$articolo->unita}).");
    }

    public function scarico(Request $request, Articolo $articolo)
    {
        $d = $request->validate(['quantita' => 'required|integer|between:1,'.Magazzino::MASSIMO, 'motivo' => 'required|string|max:200'], ['motivo.required' => 'Scrivi per chi o per che cosa.']);
        $m = $this->magazzino->muovi($articolo, 'scarico', -(int) $d['quantita'], ['motivo' => $d['motivo']]);

        return $this->fatto("Scarico registrato: ne restano {$m->saldo} ({$articolo->unita}).");
    }

    public function rettifica(Request $request, Articolo $articolo)
    {
        $d = $request->validate(['contati' => 'required|integer|between:0,'.Magazzino::MASSIMO, 'vista' => 'required|integer', 'motivo' => 'required|string|max:200'], ['motivo.required' => 'Scrivi il motivo, per esempio "Conteggio di fine anno".']);
        $m = $this->magazzino->rettifica($articolo, (int) $d['contati'], (int) $d['vista'], $d['motivo']);

        return $this->fatto($m->quantita ? 'Conteggio registrato: differenza '.($m->quantita > 0 ? '+' : '').$m->quantita.'.' : 'Conteggio registrato: nessuna differenza.');
    }

    // --- Giornale

    private function giornale(Request $request)
    {
        $giorno = fn (string $campo) => preg_match('/^\d{4}-\d\d-\d\d$/', (string) $request->query($campo)) ? $request->query($campo) : null;

        return Movimento::with(['articolo', 'annullato'])
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->whereHas('articolo', fn ($a) => $a->cerca($t))->orWhere('documento', 'like', "%$t%")->orWhere('fornitore', 'like', "%$t%")->orWhere('motivo', 'like', "%$t%")))
            ->when($request->query('tipo'), fn ($q, $t) => $q->where('tipo', $t))
            ->when($giorno('dal'), fn ($q, $g) => $q->where('created_at', '>=', "$g 00:00:00"))->when($giorno('al'), fn ($q, $g) => $q->where('created_at', '<=', "$g 23:59:59"));
    }

    public function movimenti(Request $request)
    {
        return view('magazzino.movimenti', ['movimenti' => $this->giornale($request)->latest('id')->paginate(50)->withQueryString()]);
    }

    public function esportaMovimenti(Request $request, string $formato, EsportaTabella $esporta)
    {
        $q = $this->giornale($request);
        if ($formato === 'pdf' && $q->count() > self::RIGHE_PDF) {
            return redirect()->route('magazzino.movimenti', $request->query())->withErrors('I movimenti sono troppi per un PDF: scegli un periodo più breve, oppure usa Excel o CSV.');
        }
        $pdf = $formato === 'pdf';

        return $esporta->risposta($formato, 'Giornale di magazzino', $pdf ? ['N.', 'Data', 'Movimento', 'Articolo', 'Entrati', 'Usciti', 'Giacenza', 'Fornitore e documento', 'Motivo', 'Operatore']
            : ['N.', 'Data', 'Movimento', 'Annulla il n.', 'Articolo', 'Unità', 'Entrati', 'Usciti', 'Giacenza', 'Fornitore', 'Documento', 'Prezzo', 'Motivo', 'Operatore'],
            $q->orderBy('id')->lazy(500)->map(function ($m) use ($pdf) {
                $tipo = Movimento::TIPI[$m->tipo];
                [$entrati, $usciti] = [$m->quantita > 0 ? $m->quantita : '', $m->quantita < 0 ? -$m->quantita : ''];

                return $pdf ? [$m->id, $m->created_at->format('d/m/Y H:i'), $tipo.($m->annulla_id ? " del n. {$m->annulla_id}" : ''), $m->articolo->nome, $entrati, $usciti, $m->saldo, implode(', ', array_filter([$m->fornitore, $m->documento])), $m->motivo, $m->operatore]
                    : [$m->id, $m->created_at->format('d/m/Y H:i'), $tipo, $m->annulla_id, $m->articolo->nome, $m->articolo->unita, $entrati, $usciti, $m->saldo, $m->fornitore, $m->documento, $m->prezzo === null ? '' : number_format((float) $m->prezzo, 2, ',', ''), $m->motivo, $m->operatore];
            }));
    }

    public function annulla(Request $request, Movimento $movimento)
    {
        $this->magazzino->annulla($movimento, $request->validate(['motivo' => 'required|string|max:200'], ['motivo.required' => 'Scrivi perché lo annulli.'])['motivo']);

        return $this->fatto('Movimento annullato: nel giornale restano tutti e due.');
    }
}
