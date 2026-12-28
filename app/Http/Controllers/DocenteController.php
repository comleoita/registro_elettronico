<?php

namespace App\Http\Controllers;

use App\Models\ClasseConcorso;
use App\Models\Contratto;
use App\Models\Docente;
use App\Models\LogAttivita;
use App\Services\Azioni\Anagrafica;
use App\Services\EsportaTabella;
use App\Services\ImportaAnagrafica;
use App\Services\Notifiche;
use App\Support\CodiceFiscale;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DocenteController extends Controller
{
    public function __construct(private Anagrafica $anagrafica) {}

    public function index(Request $request)
    {
        return view('docenti.index', ['docenti' => $this->anagrafica->docenti($request)->paginate(25)->withQueryString()]);
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        LogAttivita::scrivi('esportazione', null, ['elenco' => 'docenti', 'formato' => $formato]);
        $righe = $this->anagrafica->docenti($request)->get()->map(function ($d) {
            $c = $d->contratti->sortByDesc('al')->first();

            return [$d->cognome, $d->nome, $d->codice_fiscale, $d->data_nascita?->format('d/m/Y'), $d->email, $d->telefono, $d->classeConcorso?->codice,
                $d->tempo_determinato ? 'Tempo determinato' : 'Tempo indeterminato', $c?->dal->format('d/m/Y'), $c?->al->format('d/m/Y'), $c?->ore_settimanali];
        });

        return $esporta->risposta($formato, 'Elenco docenti', array_column(ImportaAnagrafica::CAMPI['docenti'], 0), $righe);
    }

    public function create()
    {
        return view('docenti.form', ['docente' => new Docente(['attivo' => true]), 'concorso' => ClasseConcorso::where('attiva', true)->orderBy('codice')->get()]);
    }

    public function store(Request $request)
    {
        $docente = Docente::create($this->valida($request));

        return $this->fatto('Docente inserito.', 'docenti.show', $docente);
    }

    public function show(Docente $docente)
    {
        $this->anagrafica->docente($docente);

        return view('docenti.show', ['docente' => $docente, 'concorso' => ClasseConcorso::where('attiva', true)->orderBy('codice')->get(), 'altri' => Docente::where('id', '!=', $docente->id)->where('attivo', true)->orderBy('cognome')->get()]);
    }

    public function edit(Docente $docente)
    {
        return view('docenti.form', ['docente' => $docente, 'concorso' => ClasseConcorso::where('attiva', true)->orWhere('id', $docente->classe_concorso_id)->orderBy('codice')->get()]);
    }

    public function update(Request $request, Docente $docente)
    {
        $dati = $this->valida($request, $docente);
        $u = $docente->user;
        // Con il codice fiscale si entra da SPID, CIE e CNS: cambiarlo vale quanto agire sull'utenza.
        $cambia = $u && strtoupper((string) $docente->codice_fiscale) !== strtoupper((string) ($dati['codice_fiscale'] ?? ''));
        if ($cambia && $u->dirigenza() && ! $request->user()->dirigente()) {
            throw ValidationException::withMessages(['codice_fiscale' => 'Il codice fiscale di chi fa parte della dirigenza lo cambia solo il dirigente scolastico.']);
        }
        $docente->update($dati);
        if ($cambia && ! $u->is($request->user())) {
            app(Notifiche::class)->invia([$u], 'accesso', 'Il tuo codice fiscale è stato modificato', 'Con il codice fiscale si entra da SPID, CIE e CNS. Se non è corretto, avvisa subito la segreteria.', route('profilo.show'));
        }

        return $this->fatto('Dati aggiornati.', 'docenti.show', $docente);
    }

    public function destroy(Docente $docente)
    {
        try {
            $docente->cattedre()->exists() ? throw new \LogicException : $docente->delete();
        } catch (\LogicException|QueryException) {
            return back()->withErrors('Il docente ha cattedre o attività registrate: disattivalo invece di eliminarlo.');
        }

        return $this->fatto('Docente eliminato.', 'docenti.index');
    }

    private function valida(Request $request, ?Docente $docente = null): array
    {
        $request->merge(['codice_fiscale' => strtoupper((string) $request->codice_fiscale) ?: null]);

        return $request->validate([
            'cognome' => 'required|string|max:80',
            'nome' => 'required|string|max:80',
            'codice_fiscale' => ['nullable', Rule::unique('docenti')->ignore($docente), fn ($a, $v, $errore) => CodiceFiscale::valido($v) || $errore('Il codice fiscale non è valido.')],
            'data_nascita' => 'nullable|date|before:today',
            'email' => 'nullable|email|max:255',
            'telefono' => 'nullable|string|max:30',
            'classe_concorso_id' => 'nullable|exists:classi_concorso,id',
            'note' => 'nullable|string|max:2000',
        ]) + ['tempo_determinato' => $request->boolean('tempo_determinato'), 'attivo' => $request->boolean('attivo')];
    }

    public function contratto(Request $request, Docente $docente)
    {
        $dati = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_contratto')))],
            'classe_concorso_id' => 'nullable|exists:classi_concorso,id',
            'docente_sostituito_id' => ['nullable', 'exists:docenti,id', Rule::notIn([$docente->id])],
            'graduatoria' => ['nullable', Rule::in(array_keys(config('registro.graduatorie')))],
            'dal' => 'required|date',
            'al' => 'required|date|after_or_equal:dal',
            'ore_settimanali' => 'required|integer|min:1|max:25',
            'protocollo' => 'nullable|string|max:60',
            'note' => 'nullable|string|max:1000',
        ]);
        if ($docente->contratti()->where('dal', '<=', $dati['al'])->where('al', '>=', $dati['dal'])->sum('ore_settimanali') + $dati['ore_settimanali'] > 24) {
            return back()->withInput()->withErrors('Nel periodo indicato il docente ha già contratti: si supererebbero le 24 ore settimanali.');
        }
        $docente->contratti()->create($dati);
        $docente->update(['tempo_determinato' => true]);

        return $this->fatto('Contratto registrato.');
    }

    public function eliminaContratto(Docente $docente, Contratto $contratto)
    {
        abort_unless($contratto->docente_id === $docente->id, 404);
        $contratto->delete();

        return $this->fatto('Contratto eliminato.');
    }

    public function determinato(Request $request)
    {
        $stato = $request->query('stato', 'attivi');
        $oggi = today()->format('Y-m-d');

        return view('docenti.determinato', [
            'stato' => $stato,
            'contratti' => Contratto::with(['docente', 'classeConcorso', 'docenteSostituito'])
                ->when($stato === 'attivi', fn ($q) => $q->valideIl())
                ->when($stato === 'scadenza', fn ($q) => $q->whereBetween('al', [$oggi, today()->addDays(30)->format('Y-m-d')]))
                ->when($stato === 'conclusi', fn ($q) => $q->where('al', '<', $oggi))
                ->orderBy('al')->paginate(30)->withQueryString(),
        ]);
    }
}
