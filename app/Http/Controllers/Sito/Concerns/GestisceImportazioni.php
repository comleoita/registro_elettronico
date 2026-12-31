<?php

namespace App\Http\Controllers\Sito\Concerns;

use App\Models\Sito\Importazione;
use App\Models\Sito\Minisito;
use App\Services\Importatore;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Passi dell'importazione, uguali per il sito della scuola (nessun minisito) e per un solo minisito. */
trait GestisceImportazioni
{
    public function __construct(private Importatore $importatore) {}

    /** Un'importazione si apre solo da dove è nata: quelle di un minisito non si vedono dagli altri né dal sito. */
    private function sua(Importazione $i, ?Minisito $m): Importazione
    {
        abort_unless($i->minisito_id === $m?->id, 404);

        return $i->setRelation('minisito', $m);
    }

    private function rotta(string $nome, ?Minisito $m, ?Importazione $i = null): string
    {
        $base = $m ? 'gestione-minisiti.importa' : 'gestione-sito.trasferimento';

        return route($nome === '' ? $base : "$base.$nome", array_values(array_filter([$m, $i])));
    }

    /** @return array<string, mixed> */
    private function comune(?Minisito $m): array
    {
        return ['m' => $m, 'tipiDi' => Importatore::tipi($m), 'rotta' => fn (string $nome, ?Importazione $i = null) => $this->rotta($nome, $m, $i)];
    }

    private function elencoImportazioni(?Minisito $m)
    {
        return view('sito.importa.index', $this->comune($m) + [
            'importazioni' => Importazione::del($m)->with('autore')->withCount(['voci as copiate_count' => fn ($q) => $q->fatte()])->latest('id')->get(), 'fonti' => Importatore::fonti(),
        ]);
    }

    private function apriImportazione(Request $request, ?Minisito $m)
    {
        $d = $request->validate(['indirizzo' => 'required|string|max:300', 'fonte' => ['nullable', Rule::in(array_keys(Importatore::fonti()))], 'titolare' => 'accepted'],
            ['titolare.accepted' => 'Conferma che il sito e i suoi contenuti sono della scuola.']);
        if (Importazione::del($m)->whereIn('stato', Importazione::IN_CORSO)->exists()) {
            throw ValidationException::withMessages(['indirizzo' => 'C\'è già un\'altra importazione in corso: aspetta che finisca, oppure eliminala.']);
        }

        return redirect($this->rotta('mostra', $m, $this->importatore->apri($d['indirizzo'], $d['fonte'] ?? null, $request->user(), $m)));
    }

    private function mostraImportazione(Importazione $i, ?Minisito $m)
    {
        return view('sito.importa.mostra', $this->comune($m) + [
            'i' => $i, 'fonte' => Importatore::fonti()[$i->fonte] ?? $i->fonte,
            'tipi' => $i->voci()->reorder()->selectRaw('tipo, count(*) as n, sum(case when coalesce(contenuto_id, minisito_contenuto_id) is null then 0 else 1 end) as fatte')->groupBy('tipo')->get()->keyBy('tipo'),
            'conteggi' => $this->conteggi($i), 'avvisi' => $i->voci()->whereNotNull('nota')->with('contenuto', 'nelMinisito')->paginate(50),
            'esempi' => $i->stato === 'pronta' ? $i->voci()->reorder()->orderByDesc('data')->limit(12)->get() : collect(),
        ]);
    }

    private function avanzaImportazione(Importazione $i)
    {
        $fatto = $this->importatore->avanza($i);
        $i->refresh();
        $c = $this->conteggi($i);

        return response()->json(['inCorso' => $i->inCorso(), 'aspetta' => ! $fatto, 'stato' => Importazione::STATI[$i->stato], 'fatte' => $c['fatte'], 'totale' => $c['totale'], 'trovate' => $c['trovate'], 'ultima' => $c['ultima']]);
    }

    private function conteggi(Importazione $i): array
    {
        $n = $i->voci()->reorder()->selectRaw('stato, count(*) as n')->groupBy('stato')->pluck('n', 'stato');
        $fatte = $n->only(['copiata', 'collegata', 'vuota', 'errore'])->sum();

        return ['trovate' => $n->sum(), 'fatte' => $fatte, 'totale' => $fatte + $n->get('attesa', 0), 'errori' => $n->get('errore', 0), 'ultima' => $i->voci()->reorder()->fatte()->latest('id')->value('titolo')];
    }

    private function avviaImportazione(Request $request, Importazione $i, ?Minisito $m)
    {
        abort_if($i->inCorso(), 409, 'L\'importazione è già in corso.');
        $d = $request->validate(['tipi' => 'required|array', 'tipi.*' => Rule::in(array_keys(Importatore::tipi($m))), 'dal' => 'nullable|date', 'stato' => ['required', Rule::in(['bozza', 'pubblicato'])]], ['tipi.required' => 'Scegli che cosa copiare.']);
        $scelte = ['tipi' => array_values($d['tipi']), 'dal' => $d['dal'] ?? null, 'stato' => $d['stato']] + ($m?->giornalino() ? ['rubriche' => $request->boolean('rubriche')] : []);
        if (! $this->importatore->avvia($i, $scelte)) {
            throw ValidationException::withMessages(['tipi' => 'Con queste scelte non c\'è nulla da copiare.']);
        }

        return redirect($this->rotta('mostra', $m, $i));
    }

    /** Riprende la ricerca interrotta da un errore di rete, oppure ricontrolla se ci sono pagine nuove. */
    private function cercaDiNuovo(Importazione $i, ?Minisito $m)
    {
        abort_if($i->inCorso(), 409, 'L\'importazione è già in corso.');
        $riprende = $i->stato === 'pronta';
        $i->update(['stato' => 'analisi', 'messaggio' => null, 'cursore' => $riprende ? ($i->cursore ?? []) : []]);

        return redirect($this->rotta('mostra', $m, $i));
    }

    private function fermaImportazione(Importazione $i)
    {
        $i->voci()->reorder()->where('stato', 'attesa')->update(['stato' => 'trovata']);
        $i->update(['stato' => $i->stato === 'analisi' ? 'pronta' : 'collegamenti']);

        return $this->fatto('Mi fermo qui: quello che è già stato copiato resta.');
    }

    private function pubblicaImportazione(Importazione $i)
    {
        $n = $this->importatore->pubblica($i);

        return $this->fatto($n === 1 ? 'Un contenuto pubblicato.' : "$n contenuti pubblicati.");
    }

    private function eliminaImportazione(Importazione $i, ?Minisito $m)
    {
        [$tolti, $tenuti] = $this->importatore->annulla($i);

        return redirect($this->rotta('', $m))->with('ok', "Importazione annullata: $tolti contenuti tolti".($tenuti ? ", $tenuti tenuti perché li avete modificati" : '').'.');
    }
}
