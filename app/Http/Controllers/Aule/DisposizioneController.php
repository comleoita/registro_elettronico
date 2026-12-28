<?php

namespace App\Http\Controllers\Aule;

use App\Http\Controllers\Controller;
use App\Models\Aule\Proposta;
use App\Models\Aule\Regola;
use App\Services\Aule\Disposizione;
use App\Services\Aule\Selezione;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Quale classe in quale aula: regole, proposte da ritoccare e conferma. */
class DisposizioneController extends Controller
{
    public function index(Disposizione $d)
    {
        return view('aule.disposizione', ['d' => $d, 'regole' => Regola::orderByDesc('obbligatoria')->orderByDesc('peso')->orderBy('id')->get(), 'proposte' => Proposta::where('anno_scolastico_id', anno_corrente()?->id)->with('autore')->latest('id')->get(),
            'classi' => Selezione::opzioniClassi($d->classi()), 'luoghi' => Selezione::opzioniLuoghi()]);
    }

    public function creaRegola(Request $request)
    {
        $classi = array_map(strval(...), array_keys(Selezione::opzioniClassi(Selezione::classi())));
        $v = $request->validate(['tipo' => ['required', Rule::in(array_keys(Regola::TIPI))], 'chi' => 'required|array', 'chi.*' => Rule::in($classi), 'altri' => 'nullable|array', 'altri.*' => Rule::in($classi), 'dove' => 'nullable|array', 'dove.*' => Rule::in(array_map(strval(...), array_keys(Selezione::opzioniLuoghi()))),
            'forza' => 'required|integer|between:0,5'], ['chi.required' => 'Scegli almeno una classe o un gruppo di classi.']);
        [, , $altri, $dove] = Regola::TIPI[$v['tipo']];
        if ($altri && empty($v['altri'])) {
            throw ValidationException::withMessages(['altri' => 'Scegli da quali classi devono stare lontane.']);
        }
        if ($dove && empty($v['dove'])) {
            throw ValidationException::withMessages(['dove' => 'Scegli almeno un luogo.']);
        }
        Regola::create(['tipo' => $v['tipo'], 'parametri' => array_filter(['chi' => $v['chi'], 'altri' => $altri ? $v['altri'] : null, 'dove' => $dove ? $v['dove'] : null])] + $this->forza($v['forza']));

        return $this->fatto('Regola aggiunta.', 'aule.disposizione');
    }

    /** 0 vuol dire obbligatoria. */
    private function forza(int $f): array
    {
        return $f ? ['obbligatoria' => false, 'peso' => $f] : ['obbligatoria' => true];
    }

    public function aggiornaRegola(Request $request, Regola $regola)
    {
        $v = $request->validate(['forza' => 'required|integer|between:-1,5']);
        $regola->update((int) $v['forza'] === -1 ? ['attiva' => false] : ['attiva' => true] + $this->forza($v['forza']));

        return $this->fatto('Regola aggiornata.', 'aule.disposizione');
    }

    public function eliminaRegola(Regola $regola)
    {
        abort_if($regola->base(), 404);
        $regola->delete();

        return $this->fatto('Regola eliminata.', 'aule.disposizione');
    }

    public function proponi(Request $request, Disposizione $d)
    {
        $v = $request->validate(['nome' => 'nullable|string|max:80', 'attuale' => 'nullable|boolean']);
        abort_if($d->classi()->isEmpty(), 422, 'Non ci sono classi in questo anno scolastico.');
        set_time_limit(120);
        $p = Proposta::create(['anno_scolastico_id' => anno_corrente()->id, 'nome' => $v['nome'] ?? null ?: 'Proposta del '.now()->format('d/m/Y H:i'), 'assegnazioni' => $request->boolean('attuale') ? $d->classi()->map->aula_id->all() : $d->calcola(), 'bloccate' => [], 'autore_id' => auth()->id()]);

        return redirect()->route('aule.disposizione.proposta', $p);
    }

    private function mia(Proposta $p): void
    {
        abort_unless($p->anno_scolastico_id === anno_corrente()?->id, 404);
    }

    public function proposta(Proposta $proposta, Disposizione $d)
    {
        $this->mia($proposta);

        return view('aule.proposta', $this->dati($proposta, $d));
    }

    private function dati(Proposta $p, Disposizione $d): array
    {
        return ['p' => $p, 'd' => $d, 'esito' => $d->valuta($p->assegnazioni), 'collisioni' => $p->confermata_il ? $d->collisioni() : []];
    }

    /** Sposta una classe; se l'aula è occupata le due classi si scambiano. */
    public function sposta(Request $request, Proposta $proposta, Disposizione $d)
    {
        $this->mia($proposta);
        abort_if($proposta->confermata_il, 422, 'Questa disposizione è già in uso: fanne una copia per modificarla.');
        $v = $request->validate(['classe' => ['required', Rule::in($d->classi()->keys())], 'aula' => ['nullable', Rule::in($d->aule()->keys())], 'blocca' => 'nullable|boolean']);
        $c = (int) $v['classe'];
        $dove = $proposta->assegnazioni;
        $bloccate = $proposta->bloccate ?? [];
        if ($request->has('blocca')) {
            $bloccate = $request->boolean('blocca') ? array_values(array_unique([...$bloccate, $c])) : array_values(array_diff($bloccate, [$c]));
        } else {
            $aula = isset($v['aula']) ? (int) $v['aula'] : null;
            $altra = $aula ? array_search($aula, $dove, true) : false;
            if ($altra !== false && $altra !== $c) {
                $dove[$altra] = $dove[$c] ?? null;
            }
            $dove[$c] = $aula;
        }
        $proposta->update(['assegnazioni' => $dove, 'bloccate' => $bloccate]);

        return $request->ajax() ? view('aule.parti.tavola', $this->dati($proposta, $d)) : redirect()->route('aule.disposizione.proposta', $proposta);
    }

    public function ricalcola(Proposta $proposta, Disposizione $d)
    {
        $this->mia($proposta);
        abort_if($proposta->confermata_il, 422, 'Questa disposizione è già in uso.');
        set_time_limit(120);
        $proposta->update(['assegnazioni' => $d->calcola(array_intersect_key($proposta->assegnazioni, array_flip($proposta->bloccate ?? [])), random_int(1, 1 << 30))]);

        return $this->fatto('Disposizione ricalcolata: le classi bloccate sono rimaste al loro posto.', 'aule.disposizione.proposta', $proposta);
    }

    public function conferma(Proposta $proposta, Disposizione $d)
    {
        $this->mia($proposta);
        if ($n = $d->valuta($proposta->assegnazioni)['obbligatorie']) {
            return back()->withErrors(['conferma' => ($n === 1 ? 'Una regola obbligatoria non è rispettata' : "$n regole obbligatorie non sono rispettate").': sposta le classi segnate in rosso, oppure cambia le regole.']);
        }
        $d->conferma($proposta);

        return $this->fatto('Disposizione confermata: aule delle classi e orario sono aggiornati.', 'aule.disposizione.proposta', $proposta);
    }

    public function ripristina(Proposta $proposta, Disposizione $d)
    {
        $this->mia($proposta);
        abort_unless($proposta->confermata_il && $proposta->prima !== null, 404);
        $d->ripristina($proposta);

        return $this->fatto('Aule e orario sono tornati come prima.', 'aule.disposizione.proposta', $proposta);
    }

    public function elimina(Proposta $proposta)
    {
        $this->mia($proposta);
        abort_if($proposta->confermata_il, 422, 'Questa disposizione è in uso.');
        $proposta->delete();

        return $this->fatto('Proposta eliminata.', 'aule.disposizione');
    }
}
