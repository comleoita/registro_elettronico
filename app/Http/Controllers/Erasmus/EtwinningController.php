<?php

namespace App\Http\Controllers\Erasmus;

use App\Http\Controllers\Controller;
use App\Models\Erasmus\DocenteEtwinning;
use App\Models\Erasmus\Progetto;
use App\Models\Erasmus\Riconoscimento;
use App\Models\Impostazione;
use App\Models\User;
use App\Services\Erasmus\Regole;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Docenti registrati, certificati di qualità e titolo di Scuola eTwinning. */
class EtwinningController extends Controller
{
    public function index(Request $request)
    {
        $docenti = DocenteEtwinning::with('user')->get()->sortBy('user.nominativo')->values();
        $riconoscimenti = Riconoscimento::with(['progetto', 'user'])->latest('data')->get();
        $dichiarate = json_decode((string) impostazione('etwinning_scuola'), true) ?: [];
        $attivi = $docenti->where('attivo', true);

        return view('erasmus.etwinning', [
            'docenti' => $docenti, 'riconoscimenti' => $riconoscimenti, 'dichiarate' => $dichiarate, 'gestisce' => $request->user()->gestisceErasmus(),
            'progetti' => Progetto::where('tipo', 'etwinning')->withCount('alunni')->latest('id')->get(),
            'tutti' => User::where('attivo', true)->whereIn('ruolo', ['docente', 'vicedirigente', 'dirigente'])->orderBy('cognome')->orderBy('nome')->get()->pluck('nominativo', 'id'),
            'requisiti' => [
                ['La scuola è registrata da almeno due anni', $attivi->contains(fn ($d) => $d->dal <= today()->subYears(2))],
                ['Almeno due docenti attivi', $attivi->count() >= 2],
                ['Almeno un Certificato di qualità nazionale negli ultimi due anni', $riconoscimenti->contains(fn ($r) => $r->tipo === 'ql_nazionale' && $r->stato === 'ottenuto' && $r->data >= today()->subYears(2))],
                ...array_map(fn ($k, $t) => [$t, in_array($k, $dichiarate, true)], array_keys(Regole::SCUOLA_ETWINNING), Regole::SCUOLA_ETWINNING),
            ],
        ]);
    }

    public function docente(Request $request)
    {
        $dati = $request->validate(['user_id' => ['required', 'integer', Rule::exists('users', 'id')->whereIn('ruolo', ['docente', 'vicedirigente', 'dirigente']), 'unique:etwinning_docenti,user_id'], 'dal' => 'required|date|before_or_equal:today'], ['user_id.unique' => 'Il docente è già nell\'elenco.']);
        DocenteEtwinning::create($dati);

        return $this->fatto('Docente aggiunto.');
    }

    public function aggiornaDocente(DocenteEtwinning $docente)
    {
        $docente->update(['attivo' => ! $docente->attivo]);

        return $this->fatto($docente->attivo ? 'Docente di nuovo attivo.' : 'Docente segnato come non attivo.');
    }

    public function eliminaDocente(DocenteEtwinning $docente)
    {
        $docente->delete();

        return $this->fatto('Docente tolto dall\'elenco.');
    }

    private function dati(Request $request): array
    {
        return $request->validate(['tipo' => ['required', Rule::in(array_keys(Riconoscimento::TIPI))], 'stato' => ['required', Rule::in(array_keys(Riconoscimento::STATI))], 'data' => 'required|date', 'progetto_id' => ['nullable', 'integer', Rule::exists('erasmus_progetti', 'id')->where('tipo', 'etwinning')], 'user_id' => 'nullable|integer|exists:users,id', 'nota' => 'nullable|string|max:300']);
    }

    public function riconoscimento(Request $request)
    {
        Riconoscimento::create($this->dati($request));

        return $this->fatto('Riconoscimento aggiunto.');
    }

    public function aggiornaRiconoscimento(Request $request, Riconoscimento $riconoscimento)
    {
        $riconoscimento->update($this->dati($request));

        return $this->fatto('Riconoscimento salvato.');
    }

    public function eliminaRiconoscimento(Riconoscimento $riconoscimento)
    {
        $riconoscimento->delete();

        return $this->fatto('Riconoscimento eliminato.');
    }

    public function scuola(Request $request)
    {
        Impostazione::scrivi('etwinning_scuola', json_encode(array_values(array_intersect(array_keys(Regole::SCUOLA_ETWINNING), (array) $request->input('dichiarate', [])))));

        return $this->fatto('Requisiti salvati.');
    }
}
