<?php

namespace App\Http\Controllers;

use App\Models\Modulo;
use App\Support\Campi;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Tipi di modulo: li compongono dirigenza e segreteria. */
class ModuloController extends Controller
{
    public function index()
    {
        return view('moduli.tipi.index', ['moduli' => Modulo::withCount('richieste')->orderByRaw('codice is null')->orderBy('nome')->get()]);
    }

    public function create()
    {
        return view('moduli.tipi.form', ['modulo' => new Modulo(['invia' => ['genitori'], 'gestisce' => ['dirigenza', 'segreteria'], 'campi' => [], 'pratica' => true, 'attivo' => true])]);
    }

    public function edit(Modulo $modulo)
    {
        return view('moduli.tipi.form', ['modulo' => $modulo]);
    }

    public function store(Request $request)
    {
        return $this->fatto('Modulo creato.', 'moduli.tipi.edit', $this->salva($request, new Modulo));
    }

    public function update(Request $request, Modulo $modulo)
    {
        $this->salva($request, $modulo);

        return $this->fatto('Modulo salvato. Le richieste già inviate restano come erano.');
    }

    private function salva(Request $request, Modulo $m): Modulo
    {
        $dati = $request->validate([
            'nome' => 'required|string|max:120', 'istruzioni' => 'nullable|string|max:50000',
            'invia' => 'required|array', 'invia.*' => Rule::in(array_keys(Modulo::INVIA)), 'gestisce' => 'required|array', 'gestisce.*' => Rule::in(array_keys(Modulo::GESTISCE)),
            'allegati_richiesti' => 'nullable|string|max:300',
            'docenti' => ['nullable', Rule::in(array_keys(Modulo::DOCENTI))], 'preavviso' => 'nullable|integer|between:0,60', 'unita' => 'nullable|in:ore,giorni',
        ] + Campi::regole('campi', Campi::MODULO), ['invia.required' => 'Indica chi può inviare il modulo.', 'gestisce.required' => 'Indica chi gestisce il modulo.']);
        [$campi, $errore] = Campi::componi($dati['campi'] ?? [], $m->campi ?? []);
        $personale = array_intersect($dati['invia'], ['docenti', 'coordinatori']);
        $errore ??= match (true) {
            $m->orario() && array_diff($dati['invia'], ['genitori', 'maggiorenni']) !== [] => 'Uscite, entrate e deroghe le chiedono solo i genitori e gli studenti maggiorenni.',
            $m->evacuazione() && array_diff($dati['invia'], $personale) !== [] => 'Il verbale di evacuazione lo compilano solo i docenti.',
            $m->personale() && $dati['invia'] !== ['docenti'] => 'Ferie, permessi, gite e scambi li chiedono solo i docenti.',
            in_array('docenti', $dati['invia'], true) && ! array_intersect($dati['gestisce'], ['dirigenza', 'segreteria']) => 'Le richieste dei docenti devono essere gestite almeno dalla dirigenza o dalla segreteria.',
            ! $campi && ! $m->orario() && ! $m->personale() => 'Aggiungi almeno una domanda.',
            default => null,
        };
        if ($errore) {
            throw ValidationException::withMessages(['campi' => $errore]);
        }
        // Le regole di entrate e uscite le decide solo il dirigente.
        if ($m->orario() && $request->user()->dirigente() && isset($dati['docenti'])) {
            $m->regole = ['protocolla' => $request->boolean('protocolla'), 'ufficio' => $request->boolean('ufficio'), 'docenti' => $dati['docenti'], 'preavviso' => (int) ($dati['preavviso'] ?? 0), 'unita' => $dati['unita'] ?? 'giorni'];
        }
        unset($dati['docenti'], $dati['preavviso'], $dati['unita']);
        $m->fill(['campi' => $campi, 'invia' => array_values($dati['invia']), 'gestisce' => array_values($dati['gestisce']),
            'unica' => $request->boolean('unica'), 'attivo' => $request->boolean('attivo'), 'allegati_obbligatori' => $request->boolean('allegati_obbligatori') && ! empty($dati['allegati_richiesti']),
            // Nei tipi pronti la presenza della pratica dipende dal collegamento con il registro.
            'pratica' => $m->orario() || $m->personale() || (! $m->evacuazione() && $request->boolean('pratica'))] + $dati)->save();

        return $m;
    }

    public function destroy(Modulo $modulo)
    {
        if ($modulo->codice || $modulo->richieste()->exists()) {
            return back()->withErrors($modulo->codice ? 'I tipi forniti con il registro non si eliminano: puoi disattivarli.' : 'Ci sono richieste inviate con questo modulo: disattivalo invece di eliminarlo.');
        }
        $modulo->delete();

        return $this->fatto('Modulo eliminato.', 'moduli.tipi.index');
    }
}
