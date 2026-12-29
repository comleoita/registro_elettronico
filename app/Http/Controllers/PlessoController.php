<?php

namespace App\Http\Controllers;

use App\Models\Aule\Edificio;
use App\Models\Docente;
use App\Models\LogAttivita;
use App\Models\OraLezione;
use App\Models\Plesso;
use App\Support\ModuliRegistro;
use App\Support\TipoScuola;
use Database\Seeders\DatiBaseSeeder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Tipo di scuola e plessi. */
class PlessoController extends Controller
{
    public function index()
    {
        return view('impostazioni.plessi', [
            'plessi' => Plesso::with('responsabile')->withCount(['classi' => fn ($q) => $q->where('anno_scolastico_id', anno_corrente()?->id), 'aule'])->orderBy('nome')->get(),
            'docenti' => Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->pluck('nominativo', 'id'),
            'ore' => OraLezione::orderBy('numero')->get(),
        ]);
    }

    public function tipo(Request $request)
    {
        $tipo = $request->validate(['istituto_tipo' => ['required', Rule::in(array_keys(config('registro.tipi_scuola')))]])['istituto_tipo'];
        if ($fuori = TipoScuola::esclusi($tipo)) {
            throw ValidationException::withMessages(['istituto_tipo' => 'Quest\'anno ci sono classi di '.implode(' e ', array_map(fn ($o) => mb_strtolower(etichetta('ordini', $o)), $fuori)).': scegli un tipo che le comprenda.']);
        }
        $prima = ModuliRegistro::accesi();
        TipoScuola::imposta($tipo);
        (new DatiBaseSeeder)->run();
        LogAttivita::scrivi('impostazioni', null, ['tipo_scuola' => $tipo]);

        $tolti = array_filter(array_diff($prima, ModuliRegistro::accesi()), fn ($m) => ! ModuliRegistro::adatto($m));

        return $this->fatto('Tipo di scuola salvato.'.($tolti ? ' Non serve più e non compare: '.implode(', ', array_map(fn ($m) => ModuliRegistro::TUTTI[$m][0], $tolti)).'. I dati restano.' : ''));
    }

    public function store(Request $request)
    {
        Plesso::create($this->valida($request));

        return $this->fatto('Plesso aggiunto.');
    }

    public function update(Request $request, Plesso $plesso)
    {
        $plesso->update($this->valida($request, $plesso));

        return $this->fatto('Plesso salvato.');
    }

    public function destroy(Plesso $plesso)
    {
        if ($plesso->classi()->exists() || $plesso->aule()->exists()) {
            return back()->withErrors('Il plesso ha classi o aule, anche di altri anni: non si può eliminare.');
        }
        Edificio::where('sede', $plesso->nome)->update(['sede' => null]);
        $plesso->delete();

        return $this->fatto('Plesso eliminato.');
    }

    private function valida(Request $request, ?Plesso $plesso = null): array
    {
        $d = $request->validate([
            'nome' => ['required', 'string', 'max:80', Rule::unique('plessi')->ignore($plesso)], 'codice' => ['nullable', 'regex:/^[A-Za-z]{2}[A-Za-z0-9]{8}$/'],
            'indirizzo' => 'nullable|string|max:150', 'comune' => 'nullable|string|max:100', 'telefono' => 'nullable|string|max:30', 'email' => 'nullable|email|max:150',
            'ordini' => 'nullable|array', 'ordini.*' => Rule::in(array_keys(config('registro.ordini'))), 'responsabile_id' => 'nullable|exists:docenti,id',
            'stesso_edificio_id' => ['nullable', Rule::exists('plessi', 'id')->whereNot('id', $plesso?->id ?? 0)],
            'ore' => 'nullable|array|max:10', 'ore.*.inizio' => 'nullable|required_with:ore.*.fine|date_format:H:i', 'ore.*.fine' => 'nullable|required_with:ore.*.inizio|date_format:H:i',
        ], ['codice.regex' => 'Il codice meccanografico ha 10 caratteri, per esempio RMEE80701A.']);
        $ore = array_values(array_filter($d['ore'] ?? [], fn ($o) => ! empty($o['inizio'])));
        foreach ($ore as $i => $o) {
            if ($o['fine'] <= $o['inizio'] || ($i && $o['inizio'] < $ore[$i - 1]['fine'])) {
                throw ValidationException::withMessages(['ore' => 'Controlla la '.($i + 1).'ª ora: gli orari devono essere in ordine.']);
            }
        }
        if ($ore && count($ore) !== $n = OraLezione::count()) {
            throw ValidationException::withMessages(['ore' => "Scrivi tutte le $n ore della scansione della scuola, oppure lasciale tutte vuote. Le classi usano solo quelle che servono."]);
        }

        return ['ore' => $ore ?: null, 'ordini' => array_values($d['ordini'] ?? []), 'codice' => isset($d['codice']) ? strtoupper($d['codice']) : null] + $d;
    }
}
