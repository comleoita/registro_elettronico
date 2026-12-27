<?php

namespace App\Http\Controllers;

use App\Models\Aula;
use App\Models\Classe;
use App\Models\Materia;
use App\Models\Riunione;
use App\Models\TipoRiunione;
use App\Services\Calendario\Convocazioni;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Calendario di scrutini e consigli: lo calcola chi gestisce le riunioni, lo vede tutto il personale. */
class CalendarioRiunioniController extends Controller
{
    private function riunioni(Request $request)
    {
        return Riunione::with(['tipo', 'classe', 'aula'])->where('anno_scolastico_id', anno_corrente()?->id)->where('data', '>=', ($request->date('dal') ?? today())->format('Y-m-d'))
            ->when(! $request->user()->gestisceRiunioni(), fn ($q) => $q->where('stato', '!=', 'calendarizzata'))->where('stato', '!=', 'annullata')->whereHas('tipo', fn ($q) => $q->where('ambito', 'classe'))
            ->when($request->query('tipo'), fn ($q, $t) => $q->where('tipo_id', $t))->orderBy('data')->orderBy('inizio')->get()->sortBy(fn ($r) => $r->data->format('Y-m-d').$r->inizio.$r->classe?->nome)->values();
    }

    public function index(Request $request)
    {
        $gestisce = $request->user()->gestisceRiunioni();

        return view('riunioni.calendario', [
            'giorni' => $this->riunioni($request)->groupBy(fn ($r) => $r->data->format('Y-m-d')), 'gestisce' => $gestisce, 'tipi' => TipoRiunione::where('attivo', true)->orderByDesc('scrutinio')->orderBy('id')->get(),
            'classi' => $gestisce ? Classe::correnti()->get()->pluck('nome', 'id') : collect(), 'materie' => $gestisce ? Materia::orderBy('nome')->pluck('nome', 'id') : collect(),
            'aule' => $gestisce ? Aula::where('attiva', true)->orderBy('nome')->pluck('nome', 'id') : collect(), 'periodi' => anno_corrente()?->periodi->pluck('nome', 'id') ?? collect(),
        ]);
    }

    public function calcola(Request $request, Convocazioni $convocazioni)
    {
        $this->consenti($request->user()->gestisceRiunioni());
        abort_unless(anno_corrente(), 422, 'Definire l\'anno scolastico corrente.');
        $dati = $request->validate([
            'tipo_id' => ['required', Rule::exists('riunioni_tipi', 'id')->where('attivo', true)], 'titolo' => 'nullable|string|max:120', 'periodo_id' => ['nullable', Rule::in(anno_corrente()->periodi->pluck('id'))],
            'classi' => 'nullable|array', 'classi.*' => Rule::in(Classe::correnti()->pluck('classi.id')), 'materie' => 'nullable|array', 'materie.*' => 'exists:materie,id',
            'dal' => 'required|date', 'al' => 'required|date|after_or_equal:dal', 'ora_inizio' => 'required|date_format:H:i', 'ora_fine' => 'required|date_format:H:i|after:ora_inizio',
            'durata' => 'required|integer|between:10,300', 'pausa' => 'nullable|integer|between:0,120', 'insieme' => 'required|integer|between:1,30', 'aule' => 'nullable|array', 'aule.*' => 'exists:aule,id', 'odg' => 'nullable|string|max:5000',
        ]);
        $tipo = TipoRiunione::find($dati['tipo_id']);
        $integrativo = $tipo->scrutinio && $request->boolean('integrativo');
        [$dal, $al] = [Carbon::parse($dati['dal']), Carbon::parse($dati['al'])];
        if ($dal->diffInDays($al) > 60) {
            return back()->withInput()->withErrors('Il periodo può durare al massimo 60 giorni.');
        }
        if ($tipo->scrutinio && empty($dati['periodo_id'])) {
            return back()->withInput()->withErrors(['periodo_id' => 'Scegli il periodo dello scrutinio.']);
        }
        $soggetti = match ($tipo->ambito) {
            'classe' => Classe::whereIn('id', $dati['classi'] ?? [])->orderBy('anno')->orderBy('sezione')->get(), 'materia' => Materia::whereIn('id', $dati['materie'] ?? [])->orderBy('nome')->get(), default => collect([null])
        };
        if ($soggetti->isEmpty()) {
            return back()->withInput()->withErrors($tipo->ambito === 'classe' ? 'Scegli almeno una classe.' : 'Scegli almeno una materia.');
        }
        $avvisi = [];
        if ($integrativo) {
            $soggetti = Convocazioni::conSospesi($soggetti, (int) $dati['periodo_id']);
            if ($soggetti->isEmpty()) {
                return back()->withInput()->withErrors('In queste classi non ci sono studenti con giudizio sospeso da scrutinare.');
            }
        }
        if ($tipo->scrutinio) {
            // Una classe già in calendario per lo stesso scrutinio non si ripete.
            $gia = Riunione::where(['periodo_id' => $dati['periodo_id'], 'integrativo' => $integrativo])->where('stato', '!=', 'annullata')->pluck('classe_id');
            if ($doppie = $soggetti->whereIn('id', $gia)->pluck('nome')->join(', ')) {
                $avvisi[] = "Già in calendario, non toccate: $doppie.";
                $soggetti = $soggetti->whereNotIn('id', $gia);
            }
        }
        $r = $convocazioni->calcola($tipo, $soggetti->values()->all(), ['dal' => $dal, 'al' => $al, 'pausa' => (int) ($dati['pausa'] ?? 0), 'insieme' => (int) $dati['insieme'], 'aule' => $dati['aule'] ?? [], 'periodo_id' => $dati['periodo_id'] ?? null,
            'sabato' => $request->boolean('sabato'), 'delegato' => $request->boolean('delegato'), 'integrativo' => $integrativo] + $dati, $request->user());
        $risposta = $this->fatto(count($r['create']).' riunioni in calendario. Controllale, poi convocale insieme: fino ad allora nessuno riceve avvisi.', 'riunioni.calendario', ['tipo' => $tipo->id, 'dal' => $dal->format('Y-m-d')]);
        $avvisi = [...$avvisi, ...$r['problemi']];

        return $avvisi ? $risposta->withErrors($avvisi) : $risposta;
    }

    /** Toglie dal calendario le riunioni non ancora convocate di un tipo, per rifare il calcolo. */
    public function svuota(Request $request)
    {
        $this->consenti($request->user()->gestisceRiunioni());
        $tipo = $request->validate(['tipo' => 'required|integer'])['tipo'];
        $da = Riunione::where(['anno_scolastico_id' => anno_corrente()?->id, 'tipo_id' => $tipo, 'stato' => 'calendarizzata'])->where('data', '>=', today()->format('Y-m-d'))->get();
        $da->each(function ($r) {
            $this->eliminaAllegati($r);
            $r->delete();
        });

        return $this->fatto("{$da->count()} riunioni non convocate tolte dal calendario.");
    }

    public function stampa(Request $request)
    {
        $riunioni = $this->riunioni($request);

        return Pdf::loadView('pdf.calendario-riunioni', ['giorni' => $riunioni->groupBy(fn ($r) => $r->data->format('Y-m-d')), 'titolo' => TipoRiunione::find($request->query('tipo'))?->nome ?? 'Scrutini e consigli di classe', 'bozza' => $riunioni->contains('stato', 'calendarizzata')])->setPaper('a4')->download('calendario-riunioni.pdf');
    }
}
