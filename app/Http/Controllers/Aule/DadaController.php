<?php

namespace App\Http\Controllers\Aule;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Aule\Ambiente;
use App\Models\Impostazione;
use App\Models\Materia;
use App\Services\Aule\Ambienti;
use App\Services\Aule\Selezione;
use App\Services\Orario\Problema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Aule dedicate alle materie (DADA): le classi si spostano, l'orario sceglie l'aula. */
class DadaController extends Controller
{
    private function classi(): array
    {
        return Selezione::opzioniClassi(Selezione::classi());
    }

    public function index()
    {
        $problema = anno_corrente() && Ambienti::attivi() ? new Problema : null;
        $ambienti = Ambiente::with(['aula', 'materia'])->get()->filter(fn ($a) => $a->aula && $a->materia);

        return view('aule.dada', [
            'gruppi' => $ambienti->groupBy('aula_id')->sort(fn ($a, $b) => strnatcasecmp($a[0]->aula->nome, $b[0]->aula->nome)), 'classi' => $this->classi(), 'carico' => $problema?->caricoAmbienti() ?? [],
            'controlli' => collect($problema?->controlli())->filter(fn ($c) => $problema && str_contains($c[1], 'aul'))->values(), 'nomi' => Aula::pluck('nome', 'id'),
            'aule' => Aula::where('attiva', true)->where('tipo', 'aula')->get()->sort(fn ($a, $b) => strnatcasecmp($a->nome, $b->nome))->mapWithKeys(fn ($a) => [$a->id => $a->nome.($a->posti ? ", {$a->posti} posti" : '')]),
            'materie' => Materia::whereNotIn('tipo', ['civica', 'sostegno'])->orderBy('nome')->pluck('nome', 'id'),
        ]);
    }

    public function attiva(Request $request)
    {
        Impostazione::scrivi('dada_attiva', $request->boolean('attiva') ? '1' : '0');
        Impostazione::scrivi('dada_ripiego', $request->boolean('ripiego') ? '1' : '0');

        return $this->fatto($request->boolean('attiva') ? 'Aule per materia attive: valgono dal prossimo orario che generi.' : 'Aule per materia spente. L\'orario in uso non cambia.');
    }

    /** Ogni aula scelta serve tutte le materie scelte; se era già dedicata a una di queste, cambiano solo le classi. */
    public function salva(Request $request)
    {
        $d = $request->validate(['aule' => 'required|array', 'aule.*' => [Rule::exists('aule', 'id')->where('tipo', 'aula')->where('attiva', true)], 'materie' => 'required|array', 'materie.*' => 'exists:materie,id', 'chi' => 'required|array', 'chi.*' => Rule::in(array_map(strval(...), array_keys($this->classi())))],
            ['aule.required' => 'Scegli almeno un\'aula.', 'materie.required' => 'Scegli almeno una materia.', 'chi.required' => 'Scegli quali classi la usano.']);
        $occupate = Aula::whereIn('id', $d['aule'])->whereHas('classi', fn ($q) => $q->correnti())->pluck('nome');
        if ($occupate->isNotEmpty() && ! $request->boolean('libera')) {
            throw ValidationException::withMessages(['aule' => 'Sono l\'aula fissa di una classe: '.$occupate->join(', ', ' e ').'. Scegline altre, oppure segna "Togli le classi da queste aule".']);
        }
        DB::transaction(function () use ($d) {
            foreach ($d['aule'] as $a) {
                Aula::find($a)->classi()->correnti()->get()->each->update(['aula_id' => null]);
                foreach ($d['materie'] as $m) {
                    Ambiente::updateOrCreate(['aula_id' => $a, 'materia_id' => $m], ['chi' => array_values($d['chi'])]);
                }
            }
        });

        return $this->fatto('Aule per materia salvate.');
    }

    public function elimina(Aula $aula)
    {
        Ambiente::where('aula_id', $aula->id)->get()->each->delete();

        return $this->fatto("{$aula->nome} non è più dedicata a una materia.");
    }
}
