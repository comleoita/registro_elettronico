<?php

namespace App\Http\Controllers\Corsi;

use App\Http\Controllers\Controller;
use App\Models\Corsi\Griglia;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Griglie di valutazione del docente. */
class GrigliaController extends Controller
{
    public function index(Request $request)
    {
        return view('corsi.griglie', ['griglie' => Griglia::where('user_id', $request->user()->id)->orderBy('nome')->get()]);
    }

    public function crea()
    {
        return view('corsi.griglia', ['griglia' => new Griglia(['nome' => '', 'dati' => ['livelli' => Griglia::LIVELLI, 'criteri' => []]])]);
    }

    public function modifica(Request $request, Griglia $griglia)
    {
        $this->consenti($griglia->user_id === $request->user()->id);

        return view('corsi.griglia', ['griglia' => $griglia]);
    }

    private function valida(Request $request): array
    {
        $dati = $request->validate([
            'nome' => 'required|string|max:120', 'livelli' => 'required|array|max:8', 'livelli.*.nome' => 'nullable|string|max:40', 'livelli.*.punti' => 'nullable|numeric|between:0,100',
            'criteri' => 'required|array|max:20', 'criteri.*.nome' => 'nullable|string|max:120', 'criteri.*.descrizione' => 'nullable|string|max:500',
        ]);
        $livelli = collect($dati['livelli'])->filter(fn ($l) => filled($l['nome'] ?? null))->map(fn ($l) => ['nome' => trim($l['nome']), 'punti' => (float) ($l['punti'] ?? 0)])->sortBy('punti')->values();
        $criteri = collect($dati['criteri'])->filter(fn ($c) => filled($c['nome'] ?? null))->map(fn ($c) => ['nome' => trim($c['nome']), 'descrizione' => trim($c['descrizione'] ?? '')])->values();
        if ($criteri->isEmpty() || $livelli->count() < 2 || $livelli->max('punti') <= 0 || $livelli->unique('punti')->count() < $livelli->count()) {
            throw ValidationException::withMessages(['criteri' => 'Servono almeno un criterio e due livelli con punti diversi.']);
        }

        return ['nome' => $dati['nome'], 'dati' => ['livelli' => $livelli->all(), 'criteri' => $criteri->all()]];
    }

    public function salva(Request $request)
    {
        Griglia::create($this->valida($request) + ['user_id' => $request->user()->id]);

        return $this->fatto('Griglia salvata.', 'corsi.griglie');
    }

    public function aggiorna(Request $request, Griglia $griglia)
    {
        $this->consenti($griglia->user_id === $request->user()->id);
        $griglia->update($this->valida($request));

        return $this->fatto('Griglia modificata. I compiti che la usano già tengono la versione precedente.', 'corsi.griglie');
    }

    public function elimina(Request $request, Griglia $griglia)
    {
        $this->consenti($griglia->user_id === $request->user()->id);
        $griglia->delete();

        return $this->fatto('Griglia eliminata. I compiti che la usano la conservano.');
    }
}
