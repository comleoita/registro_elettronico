<?php

namespace App\Services\Azioni;

use App\Models\Classe;
use App\Models\Docente;
use App\Models\OraLezione;
use App\Models\SupplenzaOraria;
use App\Models\User;
use App\Models\VariazioneOrario;
use App\Services\Notifiche;
use App\Services\Sostituzioni;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Sostituzioni giornaliere dei docenti assenti. Vale per le pagine e per le API. */
class SostituzioniGiorno extends Azione
{
    /** Giorni che docenti e studenti possono guardare in avanti; indietro no, per non ricostruire le assenze di un docente. */
    private const AVANTI = 7;

    public function __construct(private Sostituzioni $sostituzioni, private Notifiche $notifiche) {}

    public function quadro(Request $request): Sostituzioni
    {
        $data = $request->validate(['data' => 'nullable|date_format:Y-m-d'])['data'] ?? null;

        return $this->sostituzioni->del($data ? Carbon::parse($data) : today());
    }

    /** Solo chi sostituisce, dove e quando: nessun assente, motivo o compenso. */
    public function giorno(Request $request): array
    {
        $this->consenti($request->user()->vedeSostituzioni());
        $ultimo = today()->addDays(self::AVANTI);
        $data = $request->validate(['data' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.$ultimo->format('Y-m-d')]])['data'] ?? null;
        $q = $this->sostituzioni->del($data ? Carbon::parse($data) : today())->pubblico();

        return ['q' => $q, 'righe' => $q->righe, 'ore' => OraLezione::get()->keyBy('numero'), 'ultimo' => $ultimo];
    }

    /** Sostituzioni di oggi e dei prossimi giorni di un docente. */
    public function assegnate(User $u): Collection
    {
        return SupplenzaOraria::with(['classe', 'docenteAssente'])->where('supplente_id', $u->docente?->id ?? 0)->where('data', '>=', today()->format('Y-m-d'))->orderBy('data')->orderBy('ora')->get();
    }

    private function torna(string $messaggio, Sostituzioni $q): Esito
    {
        return $this->fatto($messaggio, 'sostituzioni.index', ['data' => $q->data->format('Y-m-d')]);
    }

    public function index(Request $request): array
    {
        $q = $this->quadro($request);

        return [
            'proposte' => $q->proposte(), 'q' => $q, 'righe' => $q->righe, 'intera' => $q->assenti->whereNull('ora_da'), 'parziale' => $q->assenti->whereNotNull('ora_da'), 'conta' => $q->righe->countBy('stato'),
            'disposizione' => OraLezione::orderBy('numero')->get()->mapWithKeys(fn ($o) => [$o->numero => $q->chiusura ? collect() : $q->aDisposizione($o->numero)]),
            'classi' => Classe::correnti()->get()->mapWithKeys(fn ($c) => [$c->id => $c->nome]), 'docenti' => Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo]),
            'daAvvisare' => $q->righe->pluck('supplenza')->filter()->whereNull('avvisato_il')->count(),
        ];
    }

    public function genera(Request $request): Esito
    {
        $q = $this->quadro($request);
        if ($q->chiusura) {
            $this->rifiuta($q->chiusura);
        }
        if ($q->sciopero) {
            $this->rifiuta('È un giorno di sciopero dei docenti: le sostituzioni si scelgono una per una.');
        }
        ['assegnate' => $n, 'scoperte' => $resto] = $q->genera();

        return $this->torna(match (true) {
            ! $n && ! $resto => 'Nessuna ora da coprire.',
            ! $resto => "Ore coperte: $n. Non resta nessuna ora scoperta.",
            default => "Ore coperte: $n. Restano scoperte: $resto. Scegli a mano un docente libero.",
        }, $q);
    }

    /** Toglie solo gli abbinamenti automatici, per rifarli dopo un cambiamento. */
    public function azzera(Request $request): Esito
    {
        $q = $this->quadro($request);
        $da = SupplenzaOraria::with('supplente.user', 'classe')->where('data', $q->data->format('Y-m-d'))->where('automatica', true)->get();
        $da->each(fn ($x) => $this->annulla($x));

        return $this->torna("Sostituzioni automatiche tolte: {$da->count()}.", $q);
    }

    public function store(Request $request): Esito
    {
        $q = $this->quadro($request);
        $dati = $request->validate([
            'ora' => 'required|exists:ore_lezione,numero', 'supplente_id' => 'required|exists:docenti,id', 'cattedra_id' => 'nullable|exists:cattedre,id',
            'classe_id' => ['required_without:cattedra_id', 'nullable', Rule::exists('classi', 'id')->where('anno_scolastico_id', anno_corrente()?->id)],
            'tipo' => ['nullable', Rule::in(array_keys(config('registro.tipi_supplenza')))], 'note' => 'nullable|string|max:255',
        ], ['supplente_id.required' => 'Scegli un docente.']);
        if ($errore = $q->chiusura ?? $q->assegna($dati)) {
            $this->rifiuta($errore);
        }

        return $this->torna('Sostituzione assegnata.', $q);
    }

    public function annulla(SupplenzaOraria $x): void
    {
        if ($x->avvisato_il && $x->data >= today() && $x->supplente->user) {
            $this->notifiche->invia([$x->supplente->user], 'sostituzione', 'Sostituzione annullata', "{$x->data->format('d/m/Y')}, {$x->ora}ª ora in {$x->classe->nome}.", route('home'));
        }
        $x->delete();
    }

    public function destroy(SupplenzaOraria $supplenza): Esito
    {
        $this->annulla($supplenza);

        return $this->fatto('Sostituzione annullata.');
    }

    /** Entrata posticipata o uscita anticipata di una classe, comunicata in agenda. */
    public function riduci(Request $request): Esito
    {
        $q = $this->quadro($request);
        $dati = $request->validate(['classe_id' => 'required|integer', 'tipo' => 'required|in:entrata,uscita']);
        $v = $q->riduci((int) $dati['classe_id'], $dati['tipo'], $request->user()->id);
        if (! $v) {
            $this->rifiuta('Nel frattempo la situazione è cambiata: ricarica la pagina.');
        }

        return $this->torna("{$v->classe->nome}: {$v->testo}. La comunicazione è nell'agenda di studenti e genitori.", $q);
    }

    public function ripristina(VariazioneOrario $variazione): Esito
    {
        DB::transaction(function () use ($variazione) {
            $variazione->evento?->delete();
            $variazione->delete();
        });

        return $this->fatto('Orario ripristinato: la comunicazione in agenda è stata tolta e chi l\'aveva ricevuta sarà avvisato.');
    }

    public function avvisa(Request $request): Esito
    {
        $q = $this->quadro($request);

        return $this->torna('Docenti avvisati: '.$q->avvisa().'.', $q);
    }
}
