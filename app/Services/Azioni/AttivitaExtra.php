<?php

namespace App\Services\Azioni;

use App\Models\Attestato;
use App\Models\Attivita;
use App\Models\Incontro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Attività extrascolastiche: presenze agli incontri. Vale per le pagine e per le API. */
class AttivitaExtra extends Azione
{
    public function index(Request $request): array
    {
        $u = $request->user();
        $anno = anno_corrente()?->id;
        if ($u->famiglia()) {
            return ['alunni' => $u->alunniSeguiti()->map(fn ($a) => [
                'alunno' => $a,
                'attivita' => Attivita::with(['referente', 'gruppi', 'alunni', 'incontri.aula', 'incontri.presenze'])->where('anno_scolastico_id', $anno)->whereRelation('alunni', 'alunni.id', $a->id)->orderBy('dal')->get(),
                'attestati' => Attestato::with(['attivita', 'annoScolastico'])->where('alunno_id', $a->id)->whereNull('annullato_il')->latest('emesso_il')->get(),
            ])];
        }
        $classi = $u->classiCoordinate();

        return [
            'attivita' => Attivita::with(['referente', 'docenti'])->withCount(['alunni', 'incontri', 'attestati'])->where('anno_scolastico_id', $anno)
                ->when(! $u->gestione(), fn ($q) => $q->where(fn ($w) => $w->where('referente_id', $u->docente?->id ?? 0)->orWhereRelation('docenti', 'docenti.id', $u->docente?->id ?? 0)))
                ->orderByRaw('conclusa_il is not null')->orderBy('dal')->get(),
            // Il coordinatore vede gli attestati degli studenti delle sue classi, il dirigente tutti.
            'attestati' => $classi->isEmpty() && ! $u->dirigente() ? collect() : Attestato::with(['attivita', 'alunno.iscrizioneCorrente.classe'])->where('anno_scolastico_id', $anno)->whereNull('annullato_il')
                ->when(! $u->dirigente(), fn ($q) => $q->whereHas('alunno.iscrizioneCorrente', fn ($w) => $w->whereIn('classe_id', $classi->pluck('id'))))->latest('numero')->limit(200)->get(),
        ];
    }

    /** Attività aperta da chi la gestisce o vi insegna. */
    public function scheda(Request $request, Attivita $attivita): Attivita
    {
        $this->consenti($attivita->gestisce($request->user()) || $attivita->haDocente($request->user()));

        return $attivita->load(['referente', 'docenti', 'gruppi', 'alunni.iscrizioneCorrente.classe', 'incontri.gruppo', 'incontri.aula', 'incontri.docente']);
    }

    public function incontro(Request $request, Incontro $incontro): array
    {
        $u = $request->user();
        $a = $incontro->attivita;
        $this->consenti($a->gestisce($u) || $a->haDocente($u));

        return ['incontro' => $incontro->load(['presenze', 'gruppo', 'aula']), 'attivita' => $a, 'alunni' => $a->alunni()->with('iscrizioneCorrente.classe')->get()->filter(fn ($x) => $incontro->riguarda($x)), 'puoFirmare' => $a->haDocente($u) || $u->dirigenza()];
    }

    public function presenze(Request $request, Incontro $incontro): Esito
    {
        $u = $request->user();
        $a = $incontro->attivita;
        $this->consenti(($a->haDocente($u) || $u->dirigenza()) && ! $a->conclusa_il);
        $dati = $request->validate(['argomento' => 'required|string|max:500', 'presenti' => 'nullable|array', 'minuti' => 'nullable|array', 'minuti.*' => ['nullable', 'integer', 'between:1,'.$incontro->minuti]]);
        if ($incontro->data > today()) {
            $this->rifiuta('Le presenze si registrano dal giorno dell\'incontro.');
        }
        DB::transaction(function () use ($incontro, $a, $dati, $u) {
            foreach ($a->alunni as $alunno) {
                if ($incontro->riguarda($alunno)) {
                    $presente = isset($dati['presenti'][$alunno->id]);
                    $incontro->presenze()->updateOrCreate(['alunno_id' => $alunno->id], ['minuti' => $presente ? ($dati['minuti'][$alunno->id] ?? $incontro->minuti) : 0]);
                }
            }
            $incontro->update(['argomento' => $dati['argomento'], 'registrato_il' => now(), 'docente_id' => $incontro->docente_id ?? $u->docente?->id]);
        });

        return $this->fatto('Presenze registrate.', 'attivita.show', $a);
    }
}
