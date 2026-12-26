<?php

namespace App\Http\Controllers;

use App\Models\Modello;
use App\Models\VersioneTesto;
use App\Support\TestoFormattato;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Modelli dei documenti: i generali al dirigente, quelli di un'attività al referente. */
class ModelloController extends Controller
{
    private function autorizza(Request $request, Modello $m): void
    {
        $u = $request->user();
        $this->consenti($u->dirigente() || ($m->attivita_id && $m->attivita->eReferente($u)));
    }

    public function index()
    {
        return view('modelli.index', ['modelli' => Modello::generali()->withCount('versioni')->get()->groupBy('tipo')]);
    }

    public function edit(Request $request, Modello $modello)
    {
        $this->autorizza($request, $modello);

        return view('modelli.form', ['modello' => $modello, 'versioni' => $modello->versioni()->with('autore')->limit(20)->get()]);
    }

    public function update(Request $request, Modello $modello)
    {
        $this->autorizza($request, $modello);
        $modello->update($request->validate(['nome' => 'required|string|max:100', 'testo' => ['required', 'string', 'max:100000', fn ($a, $v, $no) => TestoFormattato::vuoto($v) ? $no('Scrivi il testo.') : null]]));

        return $this->fatto('Modello salvato. La versione precedente resta fra le copie di riserva.');
    }

    /** Nuovo modello generale, copiato da uno esistente. */
    public function duplica(Request $request, Modello $modello)
    {
        $this->consenti($request->user()->dirigente() && ! $modello->attivita_id);
        $copia = Modello::create(['tipo' => $modello->tipo, 'nome' => mb_substr('Copia di '.$modello->nome, 0, 100), 'testo' => $modello->testo, 'originale' => $modello->testo]);

        return $this->fatto('Modello duplicato.', 'modelli.edit', $copia);
    }

    /** Torna al testo originale o a una copia di riserva; il testo attuale viene a sua volta conservato. */
    public function ripristina(Request $request, Modello $modello)
    {
        $this->autorizza($request, $modello);
        $dati = $request->validate(['versione' => ['nullable', Rule::exists('versioni_testo', 'id')->where('documento_type', $modello->getMorphClass())->where('documento_id', $modello->id)]]);
        $modello->update(['testo' => isset($dati['versione']) ? VersioneTesto::find($dati['versione'])->testo : $modello->originale]);

        return $this->fatto('Testo ripristinato.');
    }

    public function destroy(Request $request, Modello $modello)
    {
        $this->consenti($request->user()->dirigente() && ! $modello->attivita_id);
        if ($modello->di_sistema || $modello->inUso()) {
            return back()->withErrors($modello->di_sistema ? 'I modelli forniti con il registro non si eliminano: puoi ripristinarli.' : 'Il modello è in uso.');
        }
        $modello->delete();

        return $this->fatto('Modello eliminato.', 'modelli.index');
    }
}
