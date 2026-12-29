<?php

namespace App\Http\Controllers\Erasmus;

use App\Http\Controllers\Controller;
use App\Models\Alunno;
use App\Models\Erasmus\AlunnoEtwinning;
use App\Models\Erasmus\Avviso;
use App\Models\Erasmus\Candidatura;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Partecipante;
use App\Models\Erasmus\Progetto;
use App\Models\Erasmus\Scadenza;
use App\Services\Erasmus\Contributo;
use Illuminate\Http\Request;

/** Pagina iniziale del modulo, pagina personale e importi europei. */
class InizioController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $progetti = Progetto::visibiliA($u)->withCount('mobilita')->orderByRaw("case stato when 'attivo' then 0 when 'candidato' then 1 when 'idea' then 2 else 3 end")->latest('id')->get();
        if (! $u->vedeErasmus() && $progetti->isEmpty()) {
            return redirect()->route('erasmus.mie');
        }
        $ids = $progetti->modelKeys();
        $oggi = today()->format('Y-m-d');

        return view('erasmus.index', [
            'progetti' => $progetti,
            'scadenze' => Scadenza::aperte()->with(['progetto', 'responsabile'])->whereIn('progetto_id', $progetti->whereNotIn('stato', ['concluso', 'respinto'])->pluck('id'))->whereNotNull('scade_il')->orderBy('scade_il')->limit(8)->get(),
            'mobilita' => Mobilita::with(['progetto', 'partner'])->withCount('partecipanti')->whereIn('progetto_id', $ids)->whereIn('stato', ['programmata', 'confermata'])->orderBy('dal')->limit(12)->get(),
            'avvisi' => Avviso::with('progetto')->withCount(['candidature' => fn ($q) => $q->valide()])->whereIn('progetto_id', $ids)->whereNull('definitiva_il')->latest('id')->get(),
            'fuori' => Partecipante::whereHas('mobilita', fn ($q) => $q->whereIn('progetto_id', $ids)->where('stato', 'confermata')->where('paese', '!=', 'IT')->where('partenza', '<=', $oggi)->where('rientro', '>=', $oggi))->count(),
        ]);
    }

    /** Quello che riguarda chi guarda: selezioni aperte, candidature, viaggi e consensi. */
    public function mie(Request $request)
    {
        $u = $request->user();
        $u->alunniSeguiti()->each(fn (Alunno $a) => $a->loadMissing('iscrizioneCorrente.classe'));
        $candidature = Candidatura::di($u)->with(['avviso', 'alunno', 'user'])->latest('id')->get();

        return view('erasmus.mie', [
            'avvisi' => Avviso::pubblicati()->with('progetto')->whereNull('definitiva_il')->orderBy('scade_il')->get()->filter(fn ($a) => $a->per($u))->values(),
            'candidature' => $candidature,
            'viaggi' => Partecipante::di($u)->with(['mobilita.partner', 'mobilita.progetto', 'alunno', 'user'])->whereHas('mobilita', fn ($q) => $q->where('stato', '!=', 'annullata'))->get()->sortByDesc('mobilita.dal')->values(),
            'etwinning' => AlunnoEtwinning::di($u)->with(['progetto', 'alunno'])->get(),
            'tutor' => $u->famiglia() ? collect() : Partecipante::where('tutor_id', $u->id)->with(['mobilita', 'alunno', 'user'])->whereHas('mobilita', fn ($q) => $q->whereIn('stato', ['programmata', 'confermata', 'conclusa']))->get(),
        ]);
    }

    public function consenso(Request $request, AlunnoEtwinning $iscrizione)
    {
        $u = $request->user();
        $this->consenti(Partecipante::firma($u, $iscrizione->alunno));
        $dati = $request->validate(['consenso' => 'required|boolean', 'insieme' => 'exclude_unless:consenso,1|accepted'], ['insieme.accepted' => 'Conferma la dichiarazione per dare il consenso.']);
        $iscrizione->update(['consenso' => $dati['consenso'], 'immagini' => $dati['consenso'] && $request->boolean('immagini'), 'risposta_il' => now(), 'risposta_da' => $u->id]);

        return $this->fatto('Risposta salvata. Puoi cambiarla quando vuoi.');
    }

    public function importi(Contributo $contributo)
    {
        return view('erasmus.importi', ['i' => $contributo->importi()]);
    }

    public function salvaImporti(Request $request, Contributo $contributo)
    {
        if ($request->boolean('ripristina')) {
            $contributo->salva([]);

            return $this->fatto('Ripristinati gli importi '.config('erasmus.anno').' del registro.');
        }
        $n = 'required|numeric|min:0|max:99999';
        $dati = $request->validate(['anno' => 'required|integer|between:2021,2050', 'viaggio' => 'required|array:'.implode(',', array_keys(config('erasmus.viaggio'))), 'viaggio.*.1' => $n, 'viaggio.*.2' => $n,
            'soggiorno.alunni.*.*' => $n, 'soggiorno.personale.*.*' => $n, 'importi' => 'required|array:'.implode(',', array_keys(config('erasmus.importi'))), 'importi.*' => $n]);
        $numeri = fn ($x) => is_array($x) ? array_map(fn ($y) => is_array($y) ? array_map(floatval(...), $y) : (float) $y, $x) : $x;
        $contributo->salva(['anno' => (int) $dati['anno'], 'viaggio' => $numeri($dati['viaggio']), 'soggiorno' => array_map($numeri, $dati['soggiorno'] ?? []), 'importi' => $numeri($dati['importi'])]);

        return $this->fatto('Importi salvati: le stime dei progetti usano questi valori.');
    }
}
