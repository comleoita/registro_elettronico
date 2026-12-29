<?php

namespace App\Http\Controllers;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\ChiaveDueFattori;
use App\Models\Docente;
use App\Models\Genitore;
use App\Models\IdentitaEsterna;
use App\Models\User;
use App\Services\Credenziali;
use App\Support\CodiceFiscale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UtenteController extends Controller
{
    /** Chi può agire su un'utenza: la segreteria non tocca quelle della dirigenza, il vicario non tocca il dirigente. */
    private function autorizza(Request $request, Ruolo $ruolo): void
    {
        $u = $request->user();
        $this->consenti(match ($ruolo) {
            Ruolo::Dirigente, Ruolo::Vicedirigente => $u->dirigente(),
            Ruolo::Dsga, Ruolo::Segreteria => $u->dirigenza(),
            default => $u->gestione(),
        });
    }

    public function index(Request $request)
    {
        $ruolo = Ruolo::tryFrom((string) $request->query('ruolo'));
        $utenti = User::when($ruolo, fn ($q) => $q->where('ruolo', $ruolo))
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('cognome', 'like', "%$t%")->orWhere('nome', 'like', "%$t%")->orWhere('username', 'like', "%$t%")))
            ->orderBy('cognome')->orderBy('nome')->paginate(30)->withQueryString();

        return view('utenti.index', ['utenti' => $utenti, 'protetti' => ChiaveDueFattori::whereIn('user_id', $utenti->pluck('id'))->whereNotNull('attivo_il')->pluck('user_id')->merge(IdentitaEsterna::whereIn('user_id', $utenti->pluck('id'))->pluck('user_id')), 'senzaScheda' => Docente::whereNull('user_id')->orderBy('cognome')->get()]);
    }

    public function store(Request $request, Credenziali $credenziali)
    {
        $request->merge(['codice_fiscale' => CodiceFiscale::pulito($request->codice_fiscale)]);
        $dati = $request->validate([
            'cognome' => 'required|string|max:80', 'nome' => 'required|string|max:80', 'codice_fiscale' => CodiceFiscale::regole(), 'email' => 'nullable|email|max:255',
            'ruolo' => ['required', Rule::in(['dirigente', 'vicedirigente', 'dsga', 'segreteria', 'ata'])],
            'docente_id' => ['nullable', Rule::exists('docenti', 'id')->whereNull('user_id')],
        ]);
        $this->autorizza($request, Ruolo::from($dati['ruolo']));
        $password = $credenziali->temporanea();
        $docente = $dati['docente_id'] ?? null;
        unset($dati['docente_id']);
        $utente = User::create($dati + ['username' => $credenziali->username($dati['cognome'], $dati['nome']), 'password' => $password]);
        if ($docente && $dati['ruolo'] === 'vicedirigente') {
            Docente::find($docente)->update(['user_id' => $utente->id, 'codice_fiscale' => $dati['codice_fiscale']]);
        }

        return back()->with('credenziali', [$utente->username, $password, Credenziali::accountGoogle($utente)]);
    }

    /** Nomina o revoca di un vicedirigente tra i docenti già in anagrafica, o del DSGA tra il personale ATA. */
    public function ruolo(Request $request, User $utente)
    {
        $this->consenti($request->user()->dirigente());
        $ruolo = $request->validate(['ruolo' => ['required', Rule::in(['docente', 'vicedirigente', 'dsga', 'segreteria'])]])['ruolo'];
        abort_unless(in_array($ruolo, ['dsga', 'segreteria'], true) ? ! $utente->docente && in_array($utente->ruolo, Ruolo::ATA, true)
            : $utente->docente && in_array($utente->ruolo, [Ruolo::Docente, Ruolo::Vicedirigente], true), 422);
        $utente->update(['ruolo' => $ruolo]);

        return $this->fatto('Ruolo aggiornato.');
    }

    public function attiva(Request $request, User $utente)
    {
        $this->autorizza($request, $utente->ruolo);
        abort_if($utente->is($request->user()), 422, 'Non puoi disattivare la tua utenza.');
        $utente->update(['attivo' => ! $utente->attivo]);

        return $this->fatto($utente->attivo ? 'Utenza riattivata.' : 'Utenza disattivata.');
    }

    public function reimposta(Request $request, User $utente, Credenziali $credenziali)
    {
        $this->autorizza($request, $utente->ruolo);
        $password = $credenziali->temporanea();
        $utente->update(['password' => $password, 'cambio_password' => true, 'remember_token' => Str::random(60)]);
        DB::table('sessions')->where('user_id', $utente->id)->delete();

        return back()->with('credenziali', [$utente->username, $password, Credenziali::accountGoogle($utente)]);
    }

    /** Crea l'utenza per una scheda anagrafica che ne è priva. */
    public function crea(string $tipo, int $id, Credenziali $credenziali)
    {
        $persona = match ($tipo) {
            'alunno' => Alunno::findOrFail($id),
            'docente' => Docente::findOrFail($id),
            'genitore' => Genitore::findOrFail($id),
        };
        abort_if($persona->user_id, 422, 'Utenza già presente.');
        [$utente, $password] = $credenziali->genera($persona);

        return back()->with('credenziali', [$utente->username, $password, Credenziali::accountGoogle($utente)]);
    }
}
