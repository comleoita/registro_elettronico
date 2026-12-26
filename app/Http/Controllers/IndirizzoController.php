<?php

namespace App\Http\Controllers;

use App\Models\ClasseConcorso;
use App\Models\Indirizzo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IndirizzoController extends Controller
{
    public function index()
    {
        return view('indirizzi.index', ['gruppi' => Indirizzo::withCount('classi')->orderBy('id')->get()->groupBy('gruppo')]);
    }

    public function show(Indirizzo $indirizzo)
    {
        return view('indirizzi.show', ['indirizzo' => $indirizzo->load('materie')]);
    }

    /** Copia da adattare: curvature, sperimentazioni, quadri non ancora in elenco. */
    public function duplica(Indirizzo $indirizzo)
    {
        $copia = DB::transaction(function () use ($indirizzo) {
            $n = 1;
            while (Indirizzo::where('codice', $codice = 'SCUOLA-'.$n)->exists()) {
                $n++;
            }
            $c = $indirizzo->replicate(['da_verificare'])->fill(['codice' => $codice, 'nome' => mb_substr($indirizzo->nome, 0, 140).' (copia)', 'personalizzato' => true]);
            $c->save();
            $indirizzo->materie->each(fn ($m) => $c->materie()->create($m->only(['posizione', 'materia', 'ore1', 'ore2', 'ore3', 'ore4', 'ore5', 'classi_concorso'])));

            return $c;
        });

        return $this->fatto('Copia creata: ora puoi modificarla.', 'indirizzi.show', $copia);
    }

    public function update(Request $request, Indirizzo $indirizzo)
    {
        $dati = $request->validate([
            'nome' => 'required|string|max:160',
            'righe' => 'required|array',
            'righe.*.materia' => 'nullable|string|max:120',
            'righe.*.ore.*' => ['nullable', 'string', 'regex:/^(\?|\d{1,2}(-\d{1,2})?)$/'],
            'righe.*.classi' => 'nullable|string|max:160',
        ], ['righe.*.ore.*.regex' => 'Le ore si scrivono come numero (3), intervallo (2-3) o ? se non fissate.']);
        $codici = ClasseConcorso::pluck('codice')->all();
        $righe = [];
        foreach ($dati['righe'] as $r) {
            $materia = trim((string) ($r['materia'] ?? ''));
            if ($materia === '') {
                continue;
            }
            if (isset($righe[mb_strtolower($materia)])) {
                throw ValidationException::withMessages(['righe' => "La materia \"$materia\" compare due volte."]);
            }
            $cdc = array_filter(array_map(fn ($c) => strtoupper(trim($c)), explode(',', (string) ($r['classi'] ?? ''))));
            if ($errati = array_diff($cdc, $codici)) {
                throw ValidationException::withMessages(['righe' => "$materia: classi di concorso sconosciute (".implode(', ', $errati).').']);
            }
            $riga = ['posizione' => count($righe) + 1, 'materia' => $materia, 'classi_concorso' => implode(',', $cdc)];
            foreach (range(1, 5) as $n) {
                $riga["ore$n"] = ($r['ore'][$n] ?? '') === '' ? '0' : $r['ore'][$n];
            }
            $righe[mb_strtolower($materia)] = $riga;
        }
        if (! $righe) {
            throw ValidationException::withMessages(['righe' => 'Il quadro deve avere almeno una materia.']);
        }
        DB::transaction(function () use ($indirizzo, $dati, $righe) {
            $indirizzo->materie()->delete();
            $indirizzo->materie()->createMany(array_values($righe));
            $indirizzo->update(['nome' => $dati['nome'], 'personalizzato' => true, 'da_verificare' => null]);
            $indirizzo->load('materie')->classi->pluck('anno')->unique()->each(fn ($a) => $indirizzo->preparaMaterie($a));
        });

        return $this->fatto('Quadro orario salvato.');
    }
}
