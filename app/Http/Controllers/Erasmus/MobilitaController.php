<?php

namespace App\Http\Controllers\Erasmus;

use App\Http\Controllers\Controller;
use App\Models\Classe;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Progetto;
use App\Models\LogAttivita;
use App\Models\User;
use App\Services\Erasmus\Contributo;
use App\Services\Erasmus\Regole;
use App\Services\Erasmus\Viaggi;
use App\Services\Notifiche;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MobilitaController extends Controller
{
    private function dati(Request $request, Progetto $p): array
    {
        $dati = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Mobilita::TIPI))], 'titolo' => 'required|string|max:200', 'partner_id' => ['nullable', 'integer', Rule::exists('erasmus_partner', 'id')->where('progetto_id', $p->id)],
            'paese' => ['required', Rule::in(array_keys(config('erasmus.paesi')))], 'citta' => 'nullable|string|max:120', 'dal' => 'required|date', 'al' => 'required|date|after_or_equal:dal',
            'partenza' => 'nullable|date|before_or_equal:dal', 'rientro' => 'nullable|date|after_or_equal:al', 'distanza' => ['nullable', Rule::in(array_keys(config('erasmus.viaggio')))],
            'giorni_corso' => 'nullable|integer|between:1,60', 'obiettivi' => 'nullable|string|max:5000', 'polizza' => 'nullable|string|max:200',
        ]);
        $dati['partenza'] ??= $dati['dal'];
        $dati['rientro'] ??= $dati['al'];

        return $dati + ['verde' => $request->boolean('verde')];
    }

    private function form(Mobilita $m, Progetto $p)
    {
        abort_if($p->etwinning(), 404);

        return view('erasmus.mobilita.form', ['m' => $m, 'p' => $p, 'partner' => $p->partner]);
    }

    public function create(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->gestisce($request->user()));

        return $this->form(new Mobilita(['tipo' => 'gruppo', 'progetto_id' => $progetto->id]), $progetto);
    }

    public function store(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->gestisce($request->user()) && ! $progetto->etwinning());

        return $this->fatto('Mobilità creata. Ora aggiungi chi parte.', 'erasmus.mobilita.show', $progetto->mobilita()->create($this->dati($request, $progetto)));
    }

    public function show(Request $request, Mobilita $mobilita, Regole $regole, Contributo $contributo)
    {
        $u = $request->user();
        $mobilita->load(['progetto.persone', 'partner', 'partecipanti.alunno.iscrizioneCorrente.classe', 'partecipanti.user.docente', 'partecipanti.tutor', 'partecipanti.documenti', 'atti']);
        $this->consenti($mobilita->vede($u));
        $gestisce = $mobilita->progetto->gestisce($u);
        $vedeTutto = $gestisce || $mobilita->progetto->contabilita($u) || $mobilita->accompagna($u);
        $classe = $gestisce && $mobilita->stato === 'programmata' ? Classe::correnti()->find($request->integer('classe')) : null;

        return view('erasmus.mobilita.show', [
            'm' => $mobilita, 'gestisce' => $gestisce, 'vedeTutto' => $vedeTutto, 'classe' => $classe, 'classi' => $gestisce ? Classe::correnti()->get() : collect(),
            'controlli' => $gestisce && $mobilita->stato === 'programmata' ? $regole->mobilita($mobilita) : null, 'regole' => $regole,
            'contributo' => $mobilita->progetto->contabilita($u) && in_array($mobilita->progetto->tipo, Contributo::A_COSTI_UNITARI, true) ? $contributo->mobilita($mobilita) : null, 'giorni' => $contributo->giorni($mobilita),
            'documenti' => $vedeTutto ? $mobilita->documenti()->with(['autore', 'soggetto'])->get() : collect(),
            'personale' => $gestisce ? User::where('attivo', true)->whereIn('ruolo', ['docente', 'vicedirigente', 'dirigente', 'dsga', 'segreteria', 'ata'])->orderBy('cognome')->orderBy('nome')->get()->pluck('nominativo', 'id') : collect(),
        ]);
    }

    public function edit(Request $request, Mobilita $mobilita)
    {
        $this->consenti($mobilita->progetto->gestisce($request->user()));
        abort_unless($mobilita->stato === 'programmata', 422, 'Per cambiare i dati riporta la mobilità in programma.');

        return $this->form($mobilita, $mobilita->progetto);
    }

    public function update(Request $request, Mobilita $mobilita)
    {
        $this->consenti($mobilita->progetto->gestisce($request->user()));
        abort_unless($mobilita->stato === 'programmata', 422, 'Per cambiare i dati riporta la mobilità in programma.');
        $dati = $this->dati($request, $mobilita->progetto);
        if (Mobilita::TIPI[$dati['tipo']][1] !== Mobilita::TIPI[$mobilita->tipo][1] && $mobilita->partecipanti()->exists()) {
            return back()->withInput()->withErrors(['tipo' => 'Ci sono già partecipanti: questo tipo è rivolto ad altre persone.']);
        }
        $mobilita->fill($dati);
        // Chi ha autorizzato un viaggio diverso deve poter decidere di nuovo.
        $cambia = $mobilita->isDirty(['paese', 'citta', 'partenza', 'rientro']);
        DB::transaction(function () use ($mobilita, $cambia) {
            $mobilita->save();
            if ($cambia) {
                $mobilita->partecipanti()->whereNotNull('autorizzato')->get()->each->update(['autorizzato' => null, 'risposta_il' => null, 'risposta_da' => null]);
            }
        });

        return $this->fatto('Mobilità salvata.'.($cambia ? ' Date o destinazione sono cambiate: le autorizzazioni vanno date di nuovo.' : ''), 'erasmus.mobilita.show', $mobilita);
    }

    public function destroy(Request $request, Mobilita $mobilita)
    {
        $this->consenti($mobilita->progetto->gestisce($request->user()));
        if ($mobilita->stato !== 'programmata' || $mobilita->partecipanti()->exists() || $mobilita->documenti()->exists() || $mobilita->atti()->exists()) {
            return back()->withErrors('La mobilità ha già partecipanti o documenti: puoi annullarla, resta nell\'elenco.');
        }
        $p = $mobilita->progetto_id;
        $mobilita->delete();

        return $this->fatto('Mobilità eliminata.', 'erasmus.progetti.show', [$p, 'mobilita']);
    }

    public function stato(Request $request, Mobilita $mobilita, string $azione, Viaggi $viaggi)
    {
        $u = $request->user();
        $this->consenti($mobilita->progetto->gestisce($u));
        abort_if($mobilita->stato === 'conclusa' && ! $u->dirigenza(), 422, 'La mobilità è conclusa: può riaprirla solo la dirigenza.');
        abort_if($mobilita->stato === 'conclusa' && $azione === 'annulla', 422, 'La mobilità è conclusa.');
        $viaggi->$azione($mobilita);

        return $this->fatto(match ($azione) {
            'conferma' => $mobilita->paese === 'IT' || $mobilita->inArrivo() ? 'Mobilità confermata.' : 'Mobilità confermata. Gli studenti non risulteranno assenti e le ore dei docenti in viaggio sono da coprire.',
            'annulla' => 'Mobilità annullata: assenze e periodi all\'estero sono stati tolti.',
            'riapri' => 'La mobilità è di nuovo in programma. Finché non la confermi di nuovo, chi parte non risulta all\'estero.',
        });
    }

    public function concludi(Request $request, Mobilita $mobilita, Viaggi $viaggi)
    {
        $u = $request->user();
        $this->consenti($mobilita->progetto->gestisce($u));
        $dati = $request->validate(['presenti' => 'nullable|array', 'presenti.*' => 'integer']);
        $n = $viaggi->concludi($mobilita, $dati['presenti'] ?? [], $u);

        return $this->fatto('Mobilità conclusa.'.($n ? " Ore di scuola-lavoro assegnate a $n ".($n === 1 ? 'studente.' : 'studenti.') : ''));
    }

    public function partecipanti(Request $request, Mobilita $mobilita, Notifiche $notifiche, Viaggi $viaggi)
    {
        $this->consenti($mobilita->progetto->gestisce($request->user()));
        abort_unless($mobilita->stato === 'programmata', 422, 'Per aggiungere persone riporta la mobilità in programma.');
        $dati = $request->validate(['chi' => 'required|in:alunni,personale,esterno', 'ruolo' => 'nullable|in:partecipante,accompagnatore', 'classe_id' => 'required_if:chi,alunni|nullable|integer', 'persone' => 'required_unless:chi,esterno|array|max:200', 'persone.*' => 'integer', 'nome' => 'required_if:chi,esterno|nullable|string|max:160', 'ente' => 'nullable|string|max:200'], ['persone.required_unless' => 'Scegli almeno una persona.']);
        $per = Mobilita::TIPI[$mobilita->tipo][1];
        $ruolo = $dati['chi'] === 'personale' && ($dati['ruolo'] ?? '') === 'accompagnatore' ? 'accompagnatore' : 'partecipante';
        if (($dati['chi'] === 'alunni' && ! in_array($per, ['alunni', 'tutti'], true)) || ($dati['chi'] === 'personale' && $per === 'alunni' && $ruolo !== 'accompagnatore') || ($dati['chi'] === 'esterno' && $per !== 'esterni')) {
            throw ValidationException::withMessages(['persone' => 'Questo tipo di mobilità non è rivolto a queste persone.']);
        }
        $nuovi = collect();
        if ($dati['chi'] === 'esterno') {
            $mobilita->partecipanti()->create(['nome' => $dati['nome'], 'ente' => $dati['ente'] ?? null]);

            return $this->fatto('Persona aggiunta.');
        }
        $campo = $dati['chi'] === 'alunni' ? 'alunno_id' : 'user_id';
        $ammessi = $dati['chi'] === 'alunni' ? Classe::correnti()->findOrFail($dati['classe_id'])->alunniIl()->modelKeys() : User::where('attivo', true)->whereNotIn('ruolo', ['studente', 'genitore'])->pluck('id')->all();
        foreach (array_intersect($ammessi, $dati['persone']) as $id) {
            $p = $mobilita->partecipanti()->firstOrCreate([$campo => $id], ['ruolo' => $ruolo]);
            $p->wasRecentlyCreated && $nuovi->push($p);
        }
        $notifiche->invia($nuovi->flatMap(fn ($p) => $viaggi->utenti($p)), 'erasmus', 'Mobilità internazionale', "{$mobilita->titolo}: {$mobilita->dove}, {$mobilita->periodo}. Completa i dati per il viaggio.", route('erasmus.mie'));

        return $this->fatto($nuovi->count() === 1 ? '1 persona aggiunta.' : "{$nuovi->count()} persone aggiunte.", 'erasmus.mobilita.show', $mobilita);
    }

    /** Foglio da portare in viaggio, con i contatti per le emergenze. Ogni stampa resta nel registro delle attività. */
    public function elenco(Request $request, Mobilita $mobilita)
    {
        $u = $request->user();
        $mobilita->load(['progetto', 'partner', 'partecipanti.alunno.iscrizioneCorrente.classe', 'partecipanti.user']);
        $this->consenti($mobilita->progetto->gestisce($u) || $mobilita->accompagna($u));
        LogAttivita::scrivi('lettura', $mobilita, ['documento' => 'elenco con i contatti per le emergenze']);

        return Pdf::loadView('pdf.erasmus.elenco', ['m' => $mobilita])->setPaper('a4', 'landscape')->stream('elenco-mobilita.pdf');
    }
}
