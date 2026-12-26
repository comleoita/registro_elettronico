<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Docente;
use App\Models\OraLezione;
use App\Models\SupplenzaOraria;
use App\Models\VariazioneOrario;
use App\Services\EsportaTabella;
use App\Services\Notifiche;
use App\Services\Sostituzioni;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Sostituzioni giornaliere: riservate alla dirigenza, perché mostrano i motivi delle assenze. */
class SostituzioneController extends Controller
{
    private function quadro(Request $request, Sostituzioni $s): Sostituzioni
    {
        $data = $request->validate(['data' => 'nullable|date_format:Y-m-d'])['data'] ?? null;

        return $s->del($data ? Carbon::parse($data) : today());
    }

    private function torna(string $messaggio, Sostituzioni $q)
    {
        return $this->fatto($messaggio, 'sostituzioni.index', ['data' => $q->data->format('Y-m-d')]);
    }

    public function index(Request $request, Sostituzioni $s)
    {
        $q = $this->quadro($request, $s);

        return view('sostituzioni.index', [
            'proposte' => $q->proposte(), 'q' => $q, 'righe' => $q->righe, 'intera' => $q->assenti->whereNull('ora_da'), 'parziale' => $q->assenti->whereNotNull('ora_da'), 'conta' => $q->righe->countBy('stato'),
            'disposizione' => OraLezione::orderBy('numero')->get()->mapWithKeys(fn ($o) => [$o->numero => $q->chiusura ? collect() : $q->aDisposizione($o->numero)]),
            'classi' => Classe::correnti()->get()->mapWithKeys(fn ($c) => [$c->id => $c->nome]), 'docenti' => Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo]),
            'daAvvisare' => $q->righe->pluck('supplenza')->filter()->whereNull('avvisato_il')->count(),
        ]);
    }

    public function genera(Request $request, Sostituzioni $s)
    {
        $q = $this->quadro($request, $s);
        if ($q->chiusura) {
            return back()->withErrors($q->chiusura);
        }
        ['assegnate' => $n, 'scoperte' => $resto] = $q->genera();

        return $this->torna(match (true) {
            ! $n && ! $resto => 'Nessuna ora da coprire.',
            ! $resto => "Ore coperte: $n. Non resta nessuna ora scoperta.",
            default => "Ore coperte: $n. Restano scoperte: $resto. Scegli a mano un docente libero.",
        }, $q);
    }

    /** Toglie solo gli abbinamenti automatici, per rifarli dopo un cambiamento. */
    public function azzera(Request $request, Sostituzioni $s, Notifiche $notifiche)
    {
        $q = $this->quadro($request, $s);
        $da = SupplenzaOraria::with('supplente.user', 'classe')->where('data', $q->data->format('Y-m-d'))->where('automatica', true)->get();
        $da->each(fn ($x) => $this->annulla($x, $notifiche));

        return $this->torna("Sostituzioni automatiche tolte: {$da->count()}.", $q);
    }

    public function store(Request $request, Sostituzioni $s)
    {
        $q = $this->quadro($request, $s);
        $dati = $request->validate([
            'ora' => 'required|exists:ore_lezione,numero', 'supplente_id' => 'required|exists:docenti,id', 'cattedra_id' => 'nullable|exists:cattedre,id',
            'classe_id' => ['required_without:cattedra_id', 'nullable', Rule::exists('classi', 'id')->where('anno_scolastico_id', anno_corrente()?->id)],
            'tipo' => ['nullable', Rule::in(array_keys(config('registro.tipi_supplenza')))], 'note' => 'nullable|string|max:255',
        ], ['supplente_id.required' => 'Scegli un docente.']);
        if ($errore = $q->chiusura ?? $q->assegna($dati)) {
            return back()->withErrors($errore);
        }

        return $this->torna('Sostituzione assegnata.', $q);
    }

    private function annulla(SupplenzaOraria $x, Notifiche $notifiche): void
    {
        if ($x->avvisato_il && $x->data >= today() && $x->supplente->user) {
            $notifiche->invia([$x->supplente->user], 'sostituzione', 'Sostituzione annullata', "{$x->data->format('d/m/Y')}, {$x->ora}ª ora in {$x->classe->nome}.", route('home'));
        }
        $x->delete();
    }

    public function destroy(SupplenzaOraria $supplenza, Notifiche $notifiche)
    {
        $this->annulla($supplenza, $notifiche);

        return $this->fatto('Sostituzione annullata.');
    }

    /** Entrata posticipata o uscita anticipata di una classe, comunicata in agenda. */
    public function riduci(Request $request, Sostituzioni $s)
    {
        $q = $this->quadro($request, $s);
        $dati = $request->validate(['classe_id' => 'required|integer', 'tipo' => 'required|in:entrata,uscita']);
        $v = $q->riduci((int) $dati['classe_id'], $dati['tipo'], $request->user()->id);
        if (! $v) {
            return back()->withErrors('Nel frattempo la situazione è cambiata: ricarica la pagina.');
        }

        return $this->torna("{$v->classe->nome}: {$v->testo}. La comunicazione è nell'agenda di studenti e genitori.", $q);
    }

    public function ripristina(VariazioneOrario $variazione)
    {
        DB::transaction(function () use ($variazione) {
            $variazione->evento?->delete();
            $variazione->delete();
        });

        return $this->fatto('Orario ripristinato: la comunicazione in agenda è stata tolta e chi l\'aveva ricevuta sarà avvisato.');
    }

    public function avvisa(Request $request, Sostituzioni $s)
    {
        $q = $this->quadro($request, $s);

        return $this->torna('Docenti avvisati: '.$q->avvisa().'.', $q);
    }

    /** Foglio A3 da esporre: solo chi sostituisce, dove e la firma. Nessun assente, motivo o compenso. */
    public function stampa(Request $request, Sostituzioni $s, string $quale)
    {
        $q = $this->quadro($request, $s);
        $dati = ['q' => $q, 'ore' => OraLezione::get()->keyBy('numero')];

        return Pdf::loadView($quale === 'esporre' ? 'pdf.sostituzioni' : 'pdf.sostituzioni-dirigenza', $dati)->setPaper('a3', $quale === 'esporre' ? 'portrait' : 'landscape')
            ->download('sostituzioni-'.($quale === 'esporre' ? '' : 'dirigenza-').$q->data->format('Y-m-d').'.pdf');
    }

    public function esporta(Request $request, Sostituzioni $s, string $formato, EsportaTabella $esporta)
    {
        $q = $this->quadro($request, $s);

        return $esporta->risposta($formato, 'Sostituzioni del '.$q->data->format('d-m-Y'), ['Ora', 'Classe', 'Aula', 'Materia', 'Docente assente', 'Motivo', 'Stato', 'Sostituto', 'Tipo'],
            $q->righe->map(fn ($r) => [$r->ora.'ª', $r->nome, $r->locale, $r->materia, $r->assenze->map(fn ($a) => $a->docente->nominativo)->join(', '), $r->assenze->map(fn ($a) => etichetta('motivi_assenza_docente', $a->motivo))->join(', '),
                Sostituzioni::STATI[$r->stato], $r->supplenza?->supplente->nominativo, $r->supplenza ? etichetta('tipi_supplenza', $r->supplenza->tipo) : '']));
    }
}
