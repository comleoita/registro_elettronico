<?php

namespace App\Http\Controllers;

use App\Models\MessaggioRiunione;
use App\Models\Modello;
use App\Models\Riunione;
use App\Models\TipoRiunione;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TipoRiunioneController extends Controller
{
    public function index()
    {
        return view('riunioni.tipi', ['tipi' => TipoRiunione::withCount('riunioni')->orderByDesc('di_sistema')->orderBy('id')->get(), 'convocazioni' => Modello::generali('convocazione')->pluck('nome', 'id'), 'verbali' => Modello::generali('verbale')->pluck('nome', 'id'), 'messaggi' => MessaggioRiunione::orderBy('nome')->get()]);
    }

    private function valida(Request $request): array
    {
        $modello = fn ($t) => ['nullable', Rule::exists('modelli', 'id')->where('tipo', $t)->whereNull('attivita_id')];

        return $request->validate([
            'nome' => 'required|string|max:100', 'ambito' => 'required|in:istituto,classe,materia', 'gruppi' => 'nullable|array', 'gruppi.*' => Rule::in(array_keys(array_filter(config('registro.gruppi_destinatari'), fn ($g, $k) => $k !== 'sito_web' && in_array($g[1], [null, 'classe', 'materia'], true), ARRAY_FILTER_USE_BOTH))),
            'odg' => 'nullable|string|max:5000', 'firma' => ['required', Rule::in(array_keys(Riunione::FIRME))], 'firmatari' => ['required', Rule::in(array_keys(Riunione::FIRMATARI))], 'modello_convocazione_id' => $modello('convocazione'), 'modello_verbale_id' => $modello('verbale'),
        ]) + ['gruppi' => [], 'con_dirigente' => $request->boolean('con_dirigente'), 'attivo' => $request->boolean('attivo')];
    }

    public function store(Request $request)
    {
        TipoRiunione::create(['attivo' => true] + $this->valida($request));

        return $this->fatto('Tipo di riunione creato.');
    }

    public function update(Request $request, TipoRiunione $tipo)
    {
        $tipo->update($this->valida($request));

        return $this->fatto('Tipo di riunione aggiornato: vale per le prossime riunioni.');
    }

    public function duplica(TipoRiunione $tipo)
    {
        $copia = $tipo->replicate(['riunioni_count'])->fill(['nome' => mb_substr('Copia di '.$tipo->nome, 0, 100), 'di_sistema' => false]);
        $copia->save();

        return $this->fatto("Creato il tipo \"{$copia->nome}\": ora puoi modificarlo.");
    }

    private function messaggio(Request $request): array
    {
        return $request->validate(['nome' => 'required|string|max:100', 'oggetto' => 'required|string|max:150', 'testo' => 'required|string|max:480']);
    }

    public function creaMessaggio(Request $request)
    {
        MessaggioRiunione::create($this->messaggio($request));

        return $this->fatto('Messaggio creato.');
    }

    public function aggiornaMessaggio(Request $request, MessaggioRiunione $messaggio)
    {
        $messaggio->update($this->messaggio($request));

        return $this->fatto('Messaggio aggiornato.');
    }

    public function eliminaMessaggio(MessaggioRiunione $messaggio)
    {
        $messaggio->delete();

        return $this->fatto('Messaggio eliminato.');
    }

    public function destroy(TipoRiunione $tipo)
    {
        if ($tipo->di_sistema || $tipo->riunioni()->exists()) {
            return back()->withErrors('Questo tipo è fornito con il registro o già usato: puoi disattivarlo.');
        }
        $tipo->delete();

        return $this->fatto('Tipo di riunione eliminato.');
    }
}
