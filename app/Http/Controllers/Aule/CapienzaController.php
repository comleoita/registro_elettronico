<?php

namespace App\Http\Controllers\Aule;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Plesso;
use App\Services\Aule\Capienza;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Posti delle aule: il disegno propone, la scuola conferma. */
class CapienzaController extends Controller
{
    public function index(Capienza $capienza)
    {
        $aule = Aula::where('attiva', true)->with(['spazio.piano.edificio', 'classi' => fn ($q) => $q->correnti()])->orderBy('sede')->orderBy('tipo')->get()->sortBy([['sede', 'asc'], ['tipo', 'asc'], fn ($a, $b) => strnatcasecmp($a->nome, $b->nome)])->values();

        return view('aule.capienza', ['aule' => $aule, 'proposte' => $aule->mapWithKeys(fn ($a) => [$a->id => $capienza->proposta($a)]), 'alunni' => Capienza::alunni(), 'regole' => Capienza::regole(), 'plessi' => Plesso::scelte()]);
    }

    public function salva(Request $request)
    {
        $d = $request->validate(['posti' => 'required|array', 'posti.*' => 'nullable|integer|between:1,1000', 'accessibile' => 'nullable|array', 'accessibile.*' => 'nullable|in:0,1']);
        DB::transaction(function () use ($d) {
            foreach (Aula::whereIn('id', array_keys($d['posti']))->get() as $a) {
                $posti = $d['posti'][$a->id];
                $acc = $d['accessibile'][$a->id] ?? null;
                $a->fill(['posti' => $posti, 'accessibile' => $acc === null ? null : (bool) $acc]);
                if ($posti && ($a->isDirty('posti') || ! $a->capienza_confermata_il)) {
                    $a->capienza_confermata_il = today();
                } elseif (! $posti) {
                    $a->capienza_confermata_il = null;
                }
                $a->save();
            }
        });

        return $this->fatto('Capienze confermate.');
    }

    public function crea(Request $request)
    {
        $aula = Aula::create($request->validate(['nome' => 'required|string|max:60|unique:aule', 'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_aula')))], 'sede' => ['nullable', Rule::in(array_keys(Plesso::scelte()))], 'posti' => 'nullable|integer|between:1,1000']) + ['classi_insieme' => 1]);

        return $this->fatto("{$aula->nome} aggiunta.");
    }

    public function regole(Request $request)
    {
        $d = $request->validate(['mq' => 'required|numeric|between:0.8,10', 'adulti' => 'required|integer|between:1,5', 'persone' => 'required|integer|between:10,60', 'dichiarazione' => 'nullable|boolean']);
        $dichiarazione = $request->boolean('dichiarazione');
        if ($d['persone'] > Capienza::PERSONE && ! $dichiarazione) {
            return back()->withInput()->withErrors(['persone' => 'Per superare 26 persone in un\'aula serve la dichiarazione del titolare dell\'attività: se c\'è, segna la casella.']);
        }
        Capienza::salvaRegole(['mq' => (float) $d['mq'], 'persone' => (int) $d['persone'], 'adulti' => (int) $d['adulti'], 'dichiarazione' => $dichiarazione]);

        return $this->fatto('Regole salvate: le proposte sono aggiornate, le capienze già confermate no.');
    }
}
