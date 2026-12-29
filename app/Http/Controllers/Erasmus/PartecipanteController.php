<?php

namespace App\Http\Controllers\Erasmus;

use App\Http\Controllers\Controller;
use App\Models\Erasmus\Partecipante;
use App\Models\LogAttivita;
use App\Models\User;
use App\Services\Erasmus\Regole;
use App\Services\Notifiche;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Scheda di chi parte: dati per il viaggio, accordo, documenti e rientro. */
class PartecipanteController extends Controller
{
    public function show(Request $request, Partecipante $partecipante, Regole $regole)
    {
        $u = $request->user();
        $p = $partecipante->load(['mobilita.progetto.persone', 'mobilita.partner', 'mobilita.partecipanti', 'alunno.iscrizioneCorrente.classe', 'user', 'tutor', 'atti', 'documenti.autore', 'documenti.soggetto', 'rispondente']);
        $this->consenti($p->vede($u));
        $viaggio = $p->vedeViaggio($u);
        if ($viaggio && ! $p->suo($u) && $p->viaggio) {
            LogAttivita::scrivi('lettura', $p, ['documento' => 'dati per il viaggio']);
        }

        return view('erasmus.partecipante', [
            'p' => $p, 'm' => $p->mobilita, 'passi' => $regole->passi($p), 'gestisce' => $p->mobilita->progetto->gestisce($u), 'contabilita' => $p->mobilita->progetto->contabilita($u), 'suo' => $p->suo($u), 'risponde' => $p->risponde($u), 'viaggio' => $viaggio, 'riconosce' => $p->riconosce($u),
            'docenti' => $p->mobilita->progetto->gestisce($u) ? User::where('attivo', true)->whereIn('ruolo', ['docente', 'vicedirigente'])->orderBy('cognome')->orderBy('nome')->get()->pluck('nominativo', 'id') : collect(),
        ]);
    }

    public function update(Request $request, Partecipante $partecipante, Notifiche $notifiche)
    {
        $this->consenti($partecipante->mobilita->progetto->gestisce($request->user()));
        $dati = $request->validate([
            'tutor_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereIn('ruolo', ['docente', 'vicedirigente'])], 'tutor_ospitante' => 'nullable|string|max:160', 'risultati' => 'nullable|string|max:5000', 'attivita' => 'nullable|string|max:5000', 'valutazione' => 'nullable|string|max:5000',
            'ore_fsl' => 'nullable|numeric|between:0.5,400', 'rapporto_il' => 'nullable|date|before_or_equal:today',
        ]);
        $prima = $partecipante->tutor_id;
        $partecipante->update($dati + ['minori_opportunita' => $request->boolean('minori_opportunita'), 'lingua' => $request->boolean('lingua')]);
        if ($partecipante->tutor_id && $partecipante->tutor_id !== $prima) {
            $notifiche->invia([$partecipante->tutor_id], 'erasmus', 'Sei tutor di una mobilità', "{$partecipante->nominativo}: {$partecipante->mobilita->titolo}.", route('erasmus.partecipanti.show', $partecipante));
        }

        return $this->fatto('Scheda salvata.');
    }

    /** Dati per il viaggio e autorizzazione: li scrive chi parte o, per un minorenne, un genitore. */
    public function viaggio(Request $request, Partecipante $partecipante)
    {
        $u = $request->user();
        $this->consenti($partecipante->risponde($u) && ! $partecipante->esterno());
        abort_if(in_array($partecipante->mobilita->stato, ['conclusa', 'annullata'], true), 422, 'La mobilità non è più in programma.');
        $alunno = $partecipante->alunno;
        $dati = $request->validate(['emergenza_nome' => 'required|string|max:160', 'emergenza_telefono' => 'required|string|max:40', 'documento_tipo' => 'nullable|string|max:60', 'esigenze' => 'nullable|string|max:2000', 'documento_scade' => 'nullable|date',
            'autorizzato' => [$alunno ? 'required' : 'nullable', 'boolean'], 'insieme' => [$alunno && ! $alunno->maggiorenne() ? 'exclude_unless:autorizzato,1' : 'exclude', 'accepted']], ['insieme.accepted' => 'Conferma la dichiarazione per autorizzare la partenza.']);
        if ($partecipante->mobilita->valida() && $alunno && ! $dati['autorizzato']) {
            return back()->withInput()->withErrors(['autorizzato' => 'La mobilità è già confermata: per ritirarti contatta il docente responsabile.']);
        }
        $partecipante->update(['viaggio' => array_intersect_key($dati, Partecipante::VIAGGIO), 'documento_scade' => $dati['documento_scade'] ?? null, 'tessera' => $request->boolean('tessera'), 'immagini' => $request->boolean('immagini')]
            + ($alunno ? ['autorizzato' => $dati['autorizzato']] : []) + ['risposta_il' => now(), 'risposta_da' => $u->id]);

        return $this->fatto('Dati salvati.');
    }

    /** Il consiglio di classe, con il coordinatore, scrive prima come seguirà lo studente e poi che cosa gli riconosce. */
    public function riconoscimento(Request $request, Partecipante $partecipante)
    {
        $u = $request->user();
        $this->consenti($partecipante->riconosce($u) || $partecipante->mobilita->progetto->gestisce($u));
        $partecipante->update($request->validate(['riconoscimento' => 'nullable|string|max:5000']));

        return $this->fatto('Riconoscimento salvato.');
    }

    public function relazione(Request $request, Partecipante $partecipante)
    {
        $this->consenti($partecipante->suo($request->user()));
        abort_if($partecipante->mobilita->dal->isFuture(), 422, 'La relazione si scrive dopo la partenza.');
        $partecipante->update($request->validate(['relazione' => 'required|string|max:10000', 'rapporto_il' => 'nullable|date|before_or_equal:today']));

        return $this->fatto('Relazione salvata. Grazie!');
    }

    public function destroy(Request $request, Partecipante $partecipante)
    {
        $m = $partecipante->mobilita;
        $this->consenti($m->progetto->gestisce($request->user()));
        abort_unless($m->stato === 'programmata', 422, 'Per togliere una persona riporta la mobilità in programma.');
        if ($partecipante->documenti()->exists() || $partecipante->atti()->whereNotNull('emesso_il')->exists()) {
            return back()->withErrors("{$partecipante->nominativo} ha già dei documenti: vanno tolti prima.");
        }
        $partecipante->atti()->delete();
        $partecipante->delete();

        return $this->fatto('Persona tolta dalla mobilità.', 'erasmus.mobilita.show', $m);
    }
}
