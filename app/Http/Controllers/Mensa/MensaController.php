<?php

namespace App\Http\Controllers\Mensa;

use App\Http\Controllers\Controller;
use App\Models\Alunno;
use App\Models\Classe;
use App\Models\LogAttivita;
use App\Models\Mensa\Dieta;
use App\Models\Mensa\Disdetta;
use App\Models\Mensa\Iscrizione;
use App\Models\Mensa\Pasto;
use App\Models\User;
use App\Services\Mensa;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Presenze a pasto delle classi e pagina di ogni alunno. */
class MensaController extends Controller
{
    public function __construct(private Mensa $mensa) {}

    public function index(Request $request)
    {
        $u = $request->user();
        if ($u->famiglia()) {
            $figli = $u->alunniSeguiti();
            $iscrizioni = Iscrizione::where('anno_scolastico_id', anno_corrente()?->id)->whereIn('alunno_id', $figli->pluck('id'))->get()->keyBy('alunno_id');

            return view('mensa.famiglia', ['figli' => $figli, 'iscrizioni' => $iscrizioni, 'piatto' => $this->mensa->piatto(today()),
                'disdetti' => Disdetta::where('data', today()->format('Y-m-d'))->whereIn('alunno_id', $figli->pluck('id'))->pluck('alunno_id')->all()]);
        }
        if (! $u->gestisceMensa() && ! $u->insegnante()) {
            return redirect()->route('mensa.menu');
        }
        $data = $this->giorno($request);
        $classi = Classe::correnti()->get();
        if (! $u->gestisceMensa()) {
            $classi = $classi->filter(fn ($c) => $u->vedeMensaClasse($c, $data))->values();
        }
        $attesi = $this->mensa->attesi($classi, $data);
        $confermati = Pasto::where('data', $data->format('Y-m-d'))->whereNotNull('alunno_id')->get()->groupBy('classe_id');
        $righe = $classi->map(fn ($c) => (object) [
            'classe' => $c, 'iscritti' => count($attesi[$c->id] ?? []), 'attesi' => collect($attesi[$c->id] ?? [])->whereNull('motivo')->count(),
            'pasti' => isset($confermati[$c->id]) ? $confermati[$c->id]->where('presente', true)->count() : null,
        ])->filter(fn ($r) => $r->iscritti || $r->pasti !== null)->values();

        return view('mensa.index', ['righe' => $righe, 'data' => $data, 'aperto' => $this->mensa->aperto($data), 'limite' => $this->mensa->oraLimite(),
            'scuola' => $this->mensa->giornoDiScuola($data), 'richieste' => $u->gestisceMensa() ? Dieta::where('stato', 'richiesta')->count() : 0]);
    }

    public function classe(Request $request, Classe $classe)
    {
        $u = $request->user();
        $data = $this->giorno($request);
        $this->consenti($u->vedeMensaClasse($classe, $data));
        $attesi = $this->mensa->attesi(collect([$classe]), $data)[$classe->id] ?? collect();
        $pasti = Pasto::with('correttore')->where(['data' => $data->format('Y-m-d'), 'classe_id' => $classe->id])->get();
        $adulti = $this->adulti($classe, $u, $pasti->pluck('user_id')->filter()->all());
        $diete = Dieta::approvate()->whereIn('alunno_id', $attesi->pluck('alunno.id'))->get()->groupBy('alunno_id');

        return view('mensa.classe', [
            'classe' => $classe, 'data' => $data, 'righe' => $attesi, 'pasti' => $pasti->whereNotNull('alunno_id')->keyBy('alunno_id'),
            'adulti' => $adulti, 'adultiPresenti' => $pasti->whereNotNull('user_id')->where('presente', true)->pluck('user_id')->all(),
            // Solo l'indicazione pratica: né il tipo né il motivo.
            'diete' => $diete->map(fn ($d) => $d->pluck('indicazione')->join('; ')),
            'scrive' => $this->scrive($u, $data), 'aperto' => $this->mensa->aperto($data), 'limite' => $this->mensa->oraLimite(),
            'correzione' => $pasti->whereNotNull('corretto_il')->sortByDesc('corretto_il')->first(),
        ]);
    }

    public function conferma(Request $request, Classe $classe)
    {
        $u = $request->user();
        $data = $this->giorno($request);
        $this->consenti($u->vedeMensaClasse($classe, $data) && $this->scrive($u, $data));
        $dati = $request->validate(['presenti' => 'array', 'presenti.*' => 'integer', 'adulti' => 'array', 'adulti.*' => 'integer']);
        $righe = $this->mensa->attesi(collect([$classe]), $data)[$classe->id] ?? collect();
        if ($righe->isEmpty()) {
            throw ValidationException::withMessages(['presenti' => 'In questo giorno nessun alunno della classe è iscritto alla mensa.']);
        }
        $presenti = array_map('intval', $dati['presenti'] ?? []);
        $scelti = array_map('intval', $dati['adulti'] ?? []);
        $g = $data->format('Y-m-d');
        $tardi = ! $this->mensa->aperto($data);

        DB::transaction(function () use ($righe, $presenti, $scelti, $classe, $g, $tardi, $u) {
            $cambiati = [];
            $scrivi = function (array $chi, array $valori) use ($g, $tardi, $u, $classe, &$cambiati) {
                $p = Pasto::firstOrNew($chi + ['data' => $g]);
                $p->fill($valori + ['classe_id' => $classe->id]);
                if (! $p->isDirty()) {
                    return;
                }
                if ($tardi) {
                    $p->fill(['corretto_da' => $u->id, 'corretto_il' => now()]);
                    $cambiati[] = $chi;
                }
                $p->registrato_da = $u->id;
                $p->save();
            };
            foreach ($righe as $r) {
                $scrivi(['alunno_id' => $r->alunno->id], ['presente' => in_array($r->alunno->id, $presenti, true), 'da_casa' => $r->iscrizione->da_casa]);
            }
            foreach ($this->adulti($classe, $u, Pasto::where(['data' => $g, 'classe_id' => $classe->id])->whereNotNull('user_id')->pluck('user_id')->all()) as $a) {
                $presente = in_array($a->id, $scelti, true);
                // Un adulto già contato con un'altra classe non si conta due volte.
                if (! Pasto::where(['user_id' => $a->id, 'data' => $g])->where('classe_id', '!=', $classe->id)->exists()
                    && ($presente || Pasto::where(['user_id' => $a->id, 'data' => $g])->exists())) {
                    $scrivi(['user_id' => $a->id], ['presente' => $presente]);
                }
            }
            if ($cambiati) {
                LogAttivita::scrivi('modifica', $classe, ['evento' => 'presenze a mensa cambiate dopo l\'ora limite', 'data' => $g, 'righe' => $cambiati]);
            }
        });

        return $this->fatto('Presenze a mensa salvate.', 'mensa.index', ['data' => $g]);
    }

    public function alunno(Request $request, Alunno $alunno)
    {
        $u = $request->user();
        $this->consenti($u->vedeMensa($alunno));
        $mese = $this->mese($request);
        $iscrizione = Iscrizione::where(['alunno_id' => $alunno->id, 'anno_scolastico_id' => anno_corrente()?->id])->first();
        $prossimi = $iscrizione ? $this->mensa->prossimiGiorni($iscrizione) : [];

        return view('mensa.alunno', [
            'alunno' => $alunno, 'iscrizione' => $iscrizione, 'mese' => $mese, 'prossimi' => $prossimi, 'mensa' => $this->mensa,
            'disdette' => Disdetta::where('alunno_id', $alunno->id)->where('data', '>=', today()->format('Y-m-d'))->get()->map(fn ($d) => $d->data->format('Y-m-d'))->all(),
            'pasti' => Pasto::where('alunno_id', $alunno->id)->where('presente', true)->whereBetween('data', [$mese->format('Y-m-d'), $mese->copy()->endOfMonth()->format('Y-m-d')])->orderBy('data')->get(),
            'diete' => Dieta::where('alunno_id', $alunno->id)->latest('id')->get(),
            'agisce' => $u->agisceMensa($alunno), 'leggeDiete' => $u->leggeDieteMensa($alunno), 'gestisce' => $u->gestisceMensa(),
        ]);
    }

    public function disdici(Request $request, Alunno $alunno)
    {
        $giorno = $this->disdetta($request, $alunno);
        Disdetta::firstOrCreate(['alunno_id' => $alunno->id, 'data' => $giorno->format('Y-m-d')], ['autore_id' => $request->user()->id]);
        // Se la classe aveva già confermato, la cucina deve saperlo.
        Pasto::where(['alunno_id' => $alunno->id, 'data' => $giorno->format('Y-m-d')])->update(['presente' => false]);

        return $this->fatto('Pasto del '.$giorno->format('d/m').' disdetto.');
    }

    public function riattiva(Request $request, Alunno $alunno)
    {
        $giorno = $this->disdetta($request, $alunno);
        $chiave = ['alunno_id' => $alunno->id, 'data' => $giorno->format('Y-m-d')];
        $disdette = Disdetta::where($chiave)->get()->each->delete();
        // Torna a pasto solo chi era stato tolto dalla disdetta: un assente resta assente.
        $classe = $alunno->classe;
        $atteso = $disdette->isNotEmpty() && $classe && ($this->mensa->attesi(collect([$classe]), $giorno)[$classe->id] ?? collect())->contains(fn ($r) => $r->alunno->id === $alunno->id && $r->motivo === null);
        if ($atteso) {
            Pasto::where($chiave)->update(['presente' => true]);
        }

        return $this->fatto('Disdetta del '.$giorno->format('d/m').' annullata.');
    }

    /** Il giorno da disdire o riattivare, se si può ancora. */
    private function disdetta(Request $request, Alunno $alunno): Carbon
    {
        $u = $request->user();
        $this->consenti($u->agisceMensa($alunno));
        $giorno = Carbon::parse($request->validate(['data' => 'required|date_format:Y-m-d'])['data']);
        $i = Iscrizione::where(['alunno_id' => $alunno->id, 'anno_scolastico_id' => anno_corrente()?->id])->first();
        $errore = match (true) {
            ! $i || ! $i->vale($giorno) || ! $this->mensa->giornoDiScuola($giorno) => 'In quel giorno non è previsto il pasto.',
            $giorno->isBefore(today()) => 'Il giorno è già passato.',
            ! $u->gestisceMensa() && ! $this->mensa->aperto($giorno) => 'Per oggi si poteva fare fino alle '.$this->mensa->oraLimite().'. Chiama la scuola.',
            default => null,
        };
        if ($errore) {
            throw ValidationException::withMessages(['data' => $errore]);
        }

        return $giorno;
    }

    private function scrive(User $u, Carbon $data): bool
    {
        return ! $data->isAfter(today()->endOfDay()) && $this->mensa->giornoDiScuola($data) && ($u->gestisceMensa() || $this->mensa->aperto($data));
    }

    /** Docenti della classe, chi sta usando la pagina e chi è già stato contato. */
    private function adulti(Classe $classe, User $u, array $contati)
    {
        $docenti = $classe->cattedre()->with('docente')->get()->pluck('docente.user_id')->filter();

        return User::whereIn('id', $docenti->merge($contati)->push($u->insegnante() ? $u->id : null)->filter()->unique())->where('attivo', true)->orderBy('cognome')->orderBy('nome')->get();
    }

    private function giorno(Request $request): Carbon
    {
        return ($request->date('data') ?? today())->startOfDay();
    }

    private function mese(Request $request): Carbon
    {
        $m = (string) $request->query('mese');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? Carbon::parse("$m-01") : today()->startOfMonth();
    }
}
