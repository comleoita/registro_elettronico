<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\ConsegnaCredenziali;
use App\Models\LogAttivita;
use App\Models\Modello;
use App\Models\Sso\Applicazione;
use App\Services\Credenziali;
use App\Services\LettereCredenziali;
use App\Services\Posta;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/** Password provvisorie per molte persone insieme: segreteria e dirigenza le stampano o le mandano per email. */
class LetteraCredenzialiController extends Controller
{
    /** Oltre, il server può interrompere la stampa a metà. */
    private const MASSIMO = 400;

    public function __construct(private LettereCredenziali $lettere) {}

    /** @return array{chi: string, classi: list<int>, quali: string} */
    private function scelta(Request $request): array
    {
        $dati = $request->validate([
            'chi' => ['nullable', Rule::in(array_keys(LettereCredenziali::CHI))], 'quali' => ['nullable', Rule::in(array_keys(LettereCredenziali::QUALI))],
            'classi' => 'nullable|array', 'classi.*' => 'integer',
        ]);

        return ['chi' => $dati['chi'] ?? 'genitori', 'classi' => array_map('intval', $dati['classi'] ?? []), 'quali' => $dati['quali'] ?? 'mancanti'];
    }

    private function modello(Request $request): ?int
    {
        return $request->integer('modello_id') ? Modello::scelto('lettera_credenziali', $request->integer('modello_id'))->id : null;
    }

    public function index(Request $request, Posta $posta)
    {
        $scelta = $this->scelta($request);
        $righe = $this->lettere->destinatari(...$scelta);
        $pagina = LengthAwarePaginator::resolveCurrentPage();

        return view('utenti.lettere', $scelta + [
            'elenco' => (new LengthAwarePaginator($righe->forPage($pagina, 30), $righe->count(), 30, $pagina, ['path' => route('utenti.lettere')]))->withQueryString(),
            'scelta' => $scelta, 'modello' => $this->modello($request), 'totale' => $righe->count(), 'conEmail' => $n = $righe->filter(fn ($r) => $r->indirizzi)->count(), 'senzaEmail' => $righe->count() - $n,
            'google' => Applicazione::googleAttiva() ? $righe->filter(fn ($r) => $r->persona->user && Credenziali::accountGoogle($r->persona->user))->count() : null,
            'massimo' => self::MASSIMO, 'posta' => $posta->attiva(),
            'tutte' => Classe::correnti()->get()->sortBy([['anno', 'asc'], ['sezione', 'asc']])->pluck('nome', 'id'),
            'stati' => ConsegnaCredenziali::where('modo', 'email')->selectRaw('stato, count(*) as n')->groupBy('stato')->pluck('n', 'stato'),
            'errori' => ConsegnaCredenziali::with('user')->where('modo', 'email')->whereNotNull('errore')->where('stato', '!=', 'annullata')->latest('id')->limit(50)->get(),
        ]);
    }

    public function stampa(Request $request)
    {
        $scelta = $this->scelta($request);
        $righe = $this->lettere->destinatari(...$scelta)->when($request->boolean('senza_email'), fn ($r) => $r->reject(fn ($x) => $x->indirizzi)->values());
        if ($righe->isEmpty()) {
            return back()->withErrors('Nessuna lettera da stampare con questa scelta.');
        }
        if ($righe->count() > self::MASSIMO) {
            return back()->withErrors('Sono '.$righe->count().' lettere: se ne stampano al massimo '.self::MASSIMO.' alla volta. Scegli alcune classi.');
        }
        set_time_limit(600);
        ini_set('memory_limit', '1024M');

        return response($this->lettere->stampa($righe, $request->user(), $this->modello($request)), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="credenziali-'.$scelta['chi'].'-'.now()->format('Y-m-d-Hi').'.pdf"', 'Cache-Control' => 'no-store, private',
        ]);
    }

    public function invia(Request $request, Posta $posta)
    {
        abort_unless($posta->attiva(), 422, 'Prima va configurata la posta in uscita.');
        $scelta = $this->scelta($request);
        set_time_limit(600);
        $n = $this->lettere->spedisci($this->lettere->destinatari(...$scelta), $scelta['quali'] === 'tutti', $request->user(), $this->modello($request));
        if (! $n) {
            return back()->withErrors('Nessuna email da inviare con questa scelta.');
        }

        return $this->fatto($n === 1 ? 'Una lettera è in partenza.' : "$n lettere sono in partenza: ne partono circa 30 al minuto.");
    }

    /** Ferma le email non ancora partite. */
    public function ferma()
    {
        $n = ConsegnaCredenziali::where('stato', 'in_coda')->update(['stato' => 'annullata']);
        LogAttivita::scrivi('credenziali', null, ['invii fermati' => $n]);

        return $this->fatto($n === 1 ? 'Un invio fermato.' : "$n invii fermati.");
    }
}
