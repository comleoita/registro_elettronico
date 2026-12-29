<?php

namespace App\Http\Controllers\Magazzino;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Magazzino\Bene;
use App\Services\EsportaTabella;
use App\Services\Magazzino;
use App\Support\Etichette;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Beni durevoli di poco valore: elenco, scheda, etichette. */
class BeniController extends Controller
{
    private const ETICHETTE = 600;

    public function __construct(private Magazzino $magazzino) {}

    private function elenco(Request $request)
    {
        $mostra = $request->query('mostra');

        return Bene::with(['aula', 'aperto.affidamento'])->cerca($request->query('q'))
            ->when($request->query('categoria'), fn ($q, $c) => $q->where('categoria', $c))->when($request->integer('aula'), fn ($q, $a) => $q->where('aula_id', $a))->when($request->query('stato'), fn ($q, $s) => $q->where('stato', $s))
            ->when($mostra === 'affidati', fn ($q) => $q->has('aperto'))->when($mostra === 'liberi', fn ($q) => $q->doesntHave('aperto'))->when($mostra === 'inventario', fn ($q) => $q->where('valore', '>', Bene::SOGLIA))
            ->when($mostra === 'dismessi', fn ($q) => $q->whereNotNull('dismesso_il'), fn ($q) => $q->whereNull('dismesso_il'))->orderBy('numero');
    }

    private static function elenchi(?Bene $b = null): array
    {
        return ['categorie' => Bene::whereNotNull('categoria')->distinct()->orderBy('categoria')->pluck('categoria', 'categoria'), 'aule' => RichiesteController::aule($b?->aula_id)];
    }

    public function index(Request $request)
    {
        return view('magazzino.beni', ['beni' => $this->elenco($request)->paginate(50)->withQueryString()] + self::elenchi());
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Beni della scuola', ['Numero', 'Bene', 'Categoria', 'Matricola', 'Dove', 'Affidato a', 'Stato', 'Valore', 'Acquistato il'],
            $this->elenco($request)->get()->map(fn ($b) => [$b->codice, $b->nome, $b->categoria, $b->seriale, $b->dove, $b->aperto?->affidamento->persona, $b->dismesso_il ? 'Dismesso' : Bene::STATI[$b->stato], $b->valore === null ? '' : number_format((float) $b->valore, 2, ',', ''), $b->acquistato_il?->format('d/m/Y')]));
    }

    public function show(Request $request, Bene $bene)
    {
        $u = $request->user();
        $bene->load(['aula', 'aperto.affidamento', 'registro']);
        $this->consenti($bene->visibileA($u));
        if (! $u->gestisceMagazzino()) {
            return view('magazzino.bene-mio', ['b' => $bene]);
        }

        return view('magazzino.bene', ['b' => $bene, 'storico' => $bene->affidati()->with('affidamento')->get()] + self::elenchi($bene));
    }

    private function dati(Request $request, ?Bene $b = null): array
    {
        return $request->validate([
            'nome' => 'required|string|max:150', 'categoria' => 'nullable|string|max:60', 'seriale' => 'nullable|string|max:100', 'aula_id' => ['nullable', Rule::exists(Aula::class, 'id')], 'posto' => 'nullable|string|max:100',
            'stato' => ['required', Rule::in(array_keys(Bene::STATI))], 'valore' => 'nullable|numeric|between:0,9999999', 'acquistato_il' => 'nullable|date|before_or_equal:today', 'fornitore' => 'nullable|string|max:150', 'note' => 'nullable|string|max:500',
        ]);
    }

    private const INVENTARIO = ' Attenzione: vale più di 200 euro, quindi va iscritto nell\'inventario.';

    public function store(Request $request)
    {
        $dati = $this->dati($request);
        $quanti = (int) ($request->validate(['quanti' => 'nullable|integer|between:1,100'])['quanti'] ?? 1);
        $beni = $this->magazzino->registraBeni($dati, $quanti);
        $avviso = $beni[0]->daInventario() ? self::INVENTARIO : '';

        return $quanti === 1 ? $this->fatto("Bene {$beni[0]->codice} registrato.".$avviso, 'magazzino.beni.show', $beni[0])
            : $this->fatto("$quanti beni registrati, da {$beni[0]->codice} a {$beni->last()->codice}.".$avviso, 'magazzino.etichette', ['beni' => $beni->pluck('id')->all()]);
    }

    public function update(Request $request, Bene $bene)
    {
        // Di un bene inventariato cambiano solo i dati che non richiedono una scrittura.
        $dati = $bene->registro_id
            ? $request->validate(['categoria' => 'nullable|string|max:60', 'aula_id' => ['nullable', Rule::exists(Aula::class, 'id')], 'posto' => 'nullable|string|max:100', 'stato' => ['required', Rule::in(array_keys(Bene::STATI))], 'note' => 'nullable|string|max:500'])
            : $this->dati($request, $bene);
        $bene->update($dati);

        return $this->fatto('Bene aggiornato.');
    }

    public function dismetti(Request $request, Bene $bene)
    {
        $this->magazzino->dismetti($bene, $request->validate(['motivo' => 'required|string|max:200'], ['motivo.required' => 'Scrivi il motivo.'])['motivo']);

        return $this->fatto('Bene dismesso: la scheda e il numero restano.');
    }

    public function riprendi(Bene $bene)
    {
        $this->magazzino->dismetti($bene, null);

        return $this->fatto('Bene di nuovo in uso.');
    }

    // --- Etichette

    /** I beni spuntati, oppure tutti quelli dell'elenco filtrato. */
    private function scelti(Request $request)
    {
        $ids = array_filter(array_map('intval', (array) $request->query('beni', [])));

        return ($ids ? Bene::with('aula')->whereIn('id', array_slice($ids, 0, self::ETICHETTE))->orderBy('numero') : $this->elenco($request))->limit(self::ETICHETTE);
    }

    public function etichette(Request $request)
    {
        $formati = Etichette::FORMATI;

        return view('magazzino.etichette', ['beni' => $this->scelti($request)->get(), 'formati' => array_map(fn ($f) => $f['nome'], $formati), 'parametri' => $request->only(['beni', 'q', 'categoria', 'aula', 'stato', 'mostra']), 'massimo' => max(array_map(fn ($f) => $f['colonne'] * $f['righe'], $formati))]);
    }

    public function stampaEtichette(Request $request)
    {
        $d = $request->validate(['formato' => ['nullable', Rule::in(array_keys(Etichette::FORMATI))], 'inizio' => 'nullable|integer|between:1,100']);
        $beni = $this->scelti($request)->get();
        if ($beni->isEmpty()) {
            return redirect()->route('magazzino.beni.index')->withErrors('Nessun bene da stampare.');
        }

        return response(Etichette::beni($beni, $d['formato'] ?? '24', (int) ($d['inizio'] ?? 1)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="etichette-beni.pdf"', 'Cache-Control' => 'no-store, private']);
    }
}
