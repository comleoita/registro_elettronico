<?php

namespace App\Http\Controllers\Sidi;

use App\Http\Controllers\Controller;
use App\Models\Alunno;
use App\Models\Sidi\Invio;
use App\Services\Sidi\Codici;
use App\Services\Sidi\Flusso;
use App\Services\Sidi\Prospetti;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScambioController extends Controller
{
    public function index(Codici $codici)
    {
        $iscritti = Alunno::whereHas('iscrizioni', fn ($q) => $q->whereIn('classe_id', $codici->scuole()->flatten(1)->pluck('id'))->whereNull('al'));

        return view('sidi.index', [
            'totale' => (clone $iscritti)->count(), 'collegati' => (clone $iscritti)->whereNotNull('codice_sidi')->count(),
            'mancano' => $this->mancano($codici), 'flussi' => array_filter(Flusso::TUTTI, Flusso::attivo(...), ARRAY_FILTER_USE_KEY), 'prospetti' => Prospetti::disponibili(),
            'invii' => Invio::with('autore')->latest('id')->limit(30)->get(),
        ]);
    }

    /** @return int codici ancora da scrivere, senza contare quelli facoltativi */
    private function mancano(Codici $codici): int
    {
        $n = 0;
        foreach (array_diff_key($codici->voci(), ['scuola' => 1]) as $tipo => $righe) {
            foreach (array_keys($righe) as $rif) {
                $n += $codici->di($tipo, $rif) === null ? 1 : 0;
            }
        }

        return $n;
    }

    public function codici(Codici $codici)
    {
        return view('sidi.codici', ['codici' => $codici, 'voci' => $codici->voci()]);
    }

    public function salvaCodici(Request $request, Codici $codici)
    {
        $request->validate(['codici' => ['required', 'array:'.implode(',', array_keys(Codici::TIPI))], 'codici.*' => 'array', 'codici.*.*' => 'nullable|string|max:40']);
        $voci = $codici->voci();
        $valori = [];
        foreach ($request->input('codici') as $tipo => $righe) {
            foreach ($voci[$tipo] as $rif => $nome) {
                $k = md5((string) $rif);
                if (! array_key_exists($k, $righe)) {
                    continue;
                }
                $v = strtoupper(trim((string) $righe[$k]));
                $forma = match ($tipo) {
                    'prenotazione' => '/^[A-Z0-9]{5}$/', 'scuola' => '/^[A-Z]{4}[A-Z0-9]{6}$/', default => '/^[A-Z0-9 .\/_-]{1,'.Codici::TIPI[$tipo].'}$/',
                };
                if ($v !== '' && ! preg_match($forma, $v)) {
                    throw ValidationException::withMessages(["codici.$tipo.$k" => "$nome: il codice \"$v\" non ha la forma giusta."]);
                }
                $valori[$tipo][$rif] = $v;
            }
        }
        $codici->salva($valori);

        return redirect()->to(route('sidi.codici').'#'.array_key_first($request->input('codici')))->with('ok', 'Codici salvati.');
    }

    public function salvaPacchetto(Request $request, Codici $codici)
    {
        $request->merge(array_map(fn ($v) => strtoupper(trim((string) $v)), $request->only(array_keys(Codici::PACCHETTO))));
        $dati = $request->validate(array_map(fn ($c) => ['nullable', 'regex:'.$c[1]], Codici::PACCHETTO), [], array_map(fn ($c) => $c[0], Codici::PACCHETTO));
        $codici->salvaPacchetto($dati);

        return $this->fatto('Dati del pacchetto salvati.', 'sidi.codici');
    }

    public function esito(Request $request, Invio $invio)
    {
        $invio->update($request->validate(['stato' => ['required', Rule::in(array_keys(Invio::STATI))], 'nota' => 'nullable|string|max:500']));

        return $this->fatto('Esito salvato.', 'sidi.index');
    }

    public function elimina(Invio $invio)
    {
        $this->consenti($invio->stato === 'preparato');
        $invio->delete();

        return $this->fatto('Riga eliminata.', 'sidi.index');
    }
}
