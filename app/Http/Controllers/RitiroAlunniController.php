<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\DelegaRitiro;
use App\Models\User;
use App\Services\Notifiche;
use App\Services\RitiroAlunni;
use Illuminate\Http\Request;

class RitiroAlunniController extends Controller
{
    public function __construct(private RitiroAlunni $ritiro, private Notifiche $notifiche) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $this->consenti($this->ritiro->vede($u));
        if ($u->famiglia()) {
            $figli = $this->ritiro->figli($u)->each->load(['genitori', 'delegheRitiro' => fn ($q) => $q->where(fn ($w) => $w->aperte()->orWhere('stato', 'respinta'))->where('al', '>=', today()->format('Y-m-d'))->orderBy('nominativo')]);

            return view('ritiro.famiglia', ['figli' => $figli]);
        }
        $classi = $this->ritiro->classi($u);
        $classe = $classi->firstWhere('id', $request->integer('classe')) ?? $classi->first();
        $gestione = $u->gestione();
        $alunni = $classe->alunniIl()->load(['genitori', 'delegheRitiro' => fn ($q) => $gestione ? $q->aperte()->where('stato', 'attiva')->orderBy('nominativo') : $q->valide()->orderBy('nominativo')]);

        return view('ritiro.index', [
            'classi' => $classi, 'classe' => $classe, 'alunni' => $alunni, 'gestione' => $gestione,
            'attesa' => $gestione ? DelegaRitiro::with('alunno', 'richiedente')->where('stato', 'attesa')->aperte()->orderBy('created_at')->get() : collect(),
        ]);
    }

    /** La famiglia chiede, la scuola approva. Quella inserita dalla segreteria, con il modulo firmato in mano, vale subito. */
    public function store(Request $request, Alunno $alunno)
    {
        $u = $request->user();
        $this->consenti($this->ritiro->serve() && $this->ritiro->delega($u, $alunno));
        $dati = $request->validate([
            'nominativo' => 'required|string|max:120', 'legame' => 'required|string|max:60', 'documento' => 'required|string|max:80', 'telefono' => 'nullable|string|max:30',
            'dal' => 'required|date|after_or_equal:today', 'al' => 'required|date|after_or_equal:dal|before_or_equal:'.today()->addYear()->format('Y-m-d'), 'maggiorenne' => 'accepted',
        ], ['maggiorenne.accepted' => 'Si può delegare solo una persona maggiorenne.', 'al.before_or_equal' => 'La delega può durare al massimo un anno.']);
        unset($dati['maggiorenne']);
        if ($alunno->delegheRitiro()->aperte()->count() >= RitiroAlunni::MASSIMO) {
            return back()->withInput()->withErrors('Ci sono già '.RitiroAlunni::MASSIMO.' deleghe: revocane una prima di aggiungerne un\'altra.');
        }
        $scuola = $u->gestione();
        $delega = $alunno->delegheRitiro()->create($dati + ['chiesta_da' => $u->id] + ($scuola ? ['stato' => 'attiva', 'decisa_da' => $u->id, 'decisa_il' => now()] : []));
        // Anche l'altro genitore sa chi può ritirare il figlio.
        $altri = $this->ritiro->famiglia($alunno)->reject(fn ($g) => $g->id === $u->id);
        $this->notifiche->invia($altri, 'richiesta', 'Nuova delega al ritiro', "{$delega->nominativo} per {$alunno->nominativo}.", route('ritiro.index'));
        if (! $scuola) {
            $this->notifiche->invia(User::where('attivo', true)->whereIn('ruolo', ['dirigente', 'segreteria'])->get(), 'richiesta', 'Delega al ritiro da approvare', "{$alunno->nominativo}: {$delega->nominativo}.", route('ritiro.index'));
        }

        return $this->fatto($scuola ? 'Delega registrata: è già valida.' : 'Delega inviata: vale quando la segreteria la approva.');
    }

    public function decidi(Request $request, DelegaRitiro $delega)
    {
        $this->consenti($request->user()->gestione());
        $dati = $request->validate(['esito' => 'required|in:attiva,respinta', 'motivo' => 'nullable|required_if:esito,respinta|string|max:300'], ['motivo.required_if' => 'Scrivi perché la delega non è approvata.']);
        abort_unless($delega->stato === 'attesa', 422, 'La delega è già stata esaminata.');
        $delega->update(['stato' => $dati['esito'], 'motivo' => $dati['esito'] === 'respinta' ? $dati['motivo'] : null, 'decisa_da' => $request->user()->id, 'decisa_il' => now()]);
        $si = $delega->stato === 'attiva';
        $this->notifiche->invia($this->ritiro->famiglia($delega->alunno), 'richiesta', $si ? 'Delega al ritiro approvata' : 'Delega al ritiro non approvata', "{$delega->nominativo} per {$delega->alunno->nominativo}.".($si ? '' : ' '.$delega->motivo), route('ritiro.index'));

        return $this->fatto($si ? 'Delega approvata.' : 'Delega non approvata.');
    }

    /** Ogni genitore può revocare, anche una delega chiesta dall'altro: vale subito. */
    public function revoca(Request $request, DelegaRitiro $delega)
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $this->ritiro->figli($u)->contains('id', $delega->alunno_id));
        abort_unless(in_array($delega->stato, ['attesa', 'attiva'], true), 422, 'La delega non è più attiva.');
        $delega->update(['stato' => 'revocata', 'decisa_da' => $u->id, 'decisa_il' => now()]);
        $this->notifiche->invia($this->ritiro->famiglia($delega->alunno)->reject(fn ($g) => $g->id === $u->id), 'richiesta', 'Delega al ritiro revocata', "{$delega->nominativo} non può più ritirare {$delega->alunno->nominativo}.", route('ritiro.index'));

        return $this->fatto('Delega revocata: da ora non vale più.');
    }

    /** Uscita da solo e avvertenze, per esempio un provvedimento che esclude una persona. */
    public function alunno(Request $request, Alunno $alunno)
    {
        $this->consenti($request->user()->gestione() && RitiroAlunni::riguarda($alunno));
        $dati = $request->validate(['avviso_ritiro' => 'nullable|string|max:500']);
        $alunno->update($dati + ['uscita_autonoma' => $request->boolean('uscita_autonoma')]);

        return $this->fatto('Dati per l\'uscita salvati.');
    }
}
