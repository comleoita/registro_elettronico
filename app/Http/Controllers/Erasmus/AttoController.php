<?php

namespace App\Http\Controllers\Erasmus;

use App\Http\Controllers\Controller;
use App\Models\Erasmus\Atto;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Partecipante;
use App\Models\Modello;
use App\Services\Erasmus\Atti;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Accordi, programmi, lettere e attestati. */
class AttoController extends Controller
{
    public function __construct(private Atti $atti) {}

    private function prepara(Request $request, Model $di, array $tipi)
    {
        $tipo = $request->validate(['tipo' => ['required', Rule::in($tipi)]])['tipo'];
        $modello = $request->validate(['modello_id' => Modello::regola(Atto::TIPI[$tipo][1])])['modello_id'] ?? null;

        return redirect()->route('erasmus.atti.edit', $this->atti->prepara($di, $tipo, $modello));
    }

    public function partecipante(Request $request, Partecipante $partecipante)
    {
        $this->consenti($partecipante->mobilita->progetto->gestisce($request->user()));

        return $this->prepara($request, $partecipante, ['accordo', 'contratto', 'risultati', 'attestato', 'incarico']);
    }

    public function mobilita(Request $request, Mobilita $mobilita)
    {
        $this->consenti($mobilita->progetto->gestisce($request->user()));

        return $this->prepara($request, $mobilita, ['programma']);
    }

    private function suo(Request $request, Atto $a): void
    {
        $this->consenti($a->mobilitaDi()->progetto->gestisce($request->user()));
    }

    public function edit(Request $request, Atto $atto)
    {
        $this->suo($request, $atto);
        abort_if($atto->emesso_il, 422, 'Il documento è già emesso.');

        return view('erasmus.atto', ['a' => $atto, 'm' => $atto->mobilitaDi()]);
    }

    public function update(Request $request, Atto $atto)
    {
        $this->suo($request, $atto);
        abort_if($atto->emesso_il, 422, 'Il documento è già emesso.');
        $atto->update($request->validate(['testo' => 'required|string|max:200000']));
        if ($request->boolean('emetti')) {
            $this->atti->emetti($atto);
        }
        $s = $atto->soggetto;

        return $this->fatto($atto->emesso_il ? 'Documento emesso.' : 'Testo salvato.', $s instanceof Mobilita ? 'erasmus.mobilita.show' : 'erasmus.partecipanti.show', $s);
    }

    public function emetti(Request $request, Atto $atto)
    {
        $this->suo($request, $atto);
        $this->atti->emetti($atto);

        return $this->fatto('Documento emesso.');
    }

    public function riapri(Request $request, Atto $atto)
    {
        $this->suo($request, $atto);
        abort_if($atto->protocolli()->exists(), 422, 'Il documento è protocollato: per correggerlo va prima annullata la registrazione.');
        $atto->update(['emesso_il' => null]);

        return redirect()->route('erasmus.atti.edit', $atto);
    }

    public function pdf(Request $request, Atto $atto)
    {
        $u = $request->user();
        $s = $atto->soggetto;
        // Chi parte vede solo i documenti emessi.
        $this->consenti($s instanceof Partecipante ? $s->vede($u) && ($atto->emesso_il || ! $s->suo($u) || $s->mobilita->progetto->contabilita($u)) : $s->vede($u));

        return Pdf::loadView('pdf.erasmus.atto', ['a' => $atto])->stream($atto->codice.'.pdf');
    }
}
