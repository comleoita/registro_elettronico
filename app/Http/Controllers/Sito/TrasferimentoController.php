<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Models\Sito\Importazione;
use App\Services\Importatore;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Copia dei contenuti dal sito che la scuola aveva prima. */
class TrasferimentoController extends Controller
{
    public function __construct(private Importatore $importatore) {}

    public function index()
    {
        return view('sito.importa.index', ['importazioni' => Importazione::with('autore')->withCount(['voci as copiate_count' => fn ($q) => $q->whereNotNull('contenuto_id')])->latest('id')->get(), 'fonti' => Importatore::fonti()]);
    }

    public function crea(Request $request)
    {
        $d = $request->validate(['indirizzo' => 'required|string|max:300', 'fonte' => ['nullable', Rule::in(array_keys(Importatore::fonti()))], 'titolare' => 'accepted'],
            ['titolare.accepted' => 'Conferma che il sito e i suoi contenuti sono della scuola.']);
        if (Importazione::whereIn('stato', ['analisi', 'copia', 'collegamenti'])->exists()) {
            throw ValidationException::withMessages(['indirizzo' => 'C\'è già un\'altra importazione in corso: aspetta che finisca, oppure eliminala.']);
        }

        return redirect()->route('gestione-sito.trasferimento.mostra', $this->importatore->apri($d['indirizzo'], $d['fonte'] ?? null, $request->user()));
    }

    public function mostra(Importazione $importazione)
    {
        return view('sito.importa.mostra', [
            'i' => $importazione, 'fonte' => Importatore::fonti()[$importazione->fonte] ?? $importazione->fonte, 'tipi' => $importazione->voci()->reorder()->selectRaw('tipo, count(*) as n, sum(case when contenuto_id is null then 0 else 1 end) as fatte')->groupBy('tipo')->get()->keyBy('tipo'),
            'conteggi' => $this->conteggi($importazione), 'avvisi' => $importazione->voci()->whereNotNull('nota')->with('contenuto')->paginate(50),
            'esempi' => $importazione->stato === 'pronta' ? $importazione->voci()->reorder()->orderByDesc('data')->limit(12)->get() : collect(),
        ]);
    }

    /** La pagina aperta chiede da sola il passo successivo. */
    public function avanza(Importazione $importazione)
    {
        $fatto = $this->importatore->avanza($importazione);
        $importazione->refresh();
        $c = $this->conteggi($importazione);

        return response()->json(['inCorso' => $importazione->inCorso(), 'aspetta' => ! $fatto, 'stato' => Importazione::STATI[$importazione->stato], 'fatte' => $c['fatte'], 'totale' => $c['totale'], 'trovate' => $c['trovate'], 'ultima' => $c['ultima']]);
    }

    private function conteggi(Importazione $i): array
    {
        $n = $i->voci()->reorder()->selectRaw('stato, count(*) as n')->groupBy('stato')->pluck('n', 'stato');
        $fatte = $n->only(['copiata', 'collegata', 'vuota', 'errore'])->sum();

        return ['trovate' => $n->sum(), 'fatte' => $fatte, 'totale' => $fatte + $n->get('attesa', 0), 'errori' => $n->get('errore', 0), 'ultima' => $i->voci()->reorder()->whereNotNull('contenuto_id')->latest('id')->value('titolo')];
    }

    public function avvia(Request $request, Importazione $importazione)
    {
        abort_if($importazione->inCorso(), 409, 'L\'importazione è già in corso.');
        $d = $request->validate(['tipi' => 'required|array', 'tipi.*' => Rule::in(array_keys(config('sito.tipi'))), 'dal' => 'nullable|date', 'stato' => ['required', Rule::in(['bozza', 'pubblicato'])]], ['tipi.required' => 'Scegli che cosa copiare.']);
        if (! $this->importatore->avvia($importazione, ['tipi' => array_values($d['tipi']), 'dal' => $d['dal'] ?? null, 'stato' => $d['stato']])) {
            throw ValidationException::withMessages(['tipi' => 'Con queste scelte non c\'è nulla da copiare.']);
        }

        return redirect()->route('gestione-sito.trasferimento.mostra', $importazione);
    }

    /** Riprende la ricerca interrotta da un errore di rete, oppure ricontrolla se ci sono pagine nuove. */
    public function cerca(Importazione $importazione)
    {
        abort_if($importazione->inCorso(), 409, 'L\'importazione è già in corso.');
        $riprende = $importazione->stato === 'pronta';
        $importazione->update(['stato' => 'analisi', 'messaggio' => null, 'cursore' => $riprende ? ($importazione->cursore ?? []) : []]);

        return redirect()->route('gestione-sito.trasferimento.mostra', $importazione);
    }

    public function ferma(Importazione $importazione)
    {
        $importazione->voci()->reorder()->where('stato', 'attesa')->update(['stato' => 'trovata']);
        $importazione->update(['stato' => $importazione->stato === 'analisi' ? 'pronta' : 'collegamenti']);

        return $this->fatto('Mi fermo qui: quello che è già stato copiato resta.');
    }

    public function pubblica(Importazione $importazione)
    {
        $n = $this->importatore->pubblica($importazione);

        return $this->fatto($n === 1 ? 'Un contenuto pubblicato.' : "$n contenuti pubblicati.");
    }

    public function elimina(Importazione $importazione)
    {
        [$tolti, $tenuti] = $this->importatore->annulla($importazione);

        return $this->fatto("Importazione annullata: $tolti contenuti tolti".($tenuti ? ", $tenuti tenuti perché li avete modificati" : '').'.', 'gestione-sito.trasferimento');
    }
}
