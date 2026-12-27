<?php

namespace App\Http\Controllers\Corsi;

use App\Http\Controllers\Controller;
use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Attivita;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Corso;
use App\Models\Corsi\Gruppo;
use App\Models\Docente;
use App\Models\User;
use App\Services\ClasseVirtuale;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Elenco dei corsi, pagine del corso e corsi liberi. */
class CorsoController extends Controller
{
    public function __construct(private ClasseVirtuale $servizio) {}

    /** Figlio scelto dal genitore, o lo studente stesso. */
    private function alunno(Request $request): ?Alunno
    {
        $seguiti = $request->user()->alunniSeguiti();

        return $seguiti->firstWhere('id', $request->integer('alunno')) ?? $seguiti->first(fn ($a) => $a->classe) ?? $seguiti->first();
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $this->consenti(! $u->segreteria());
        $anno = $request->integer('anno') ? AnnoScolastico::findOrFail($request->integer('anno')) : anno_corrente();
        if ($u->famiglia()) {
            $a = $this->alunno($request);
            $corsi = $a ? $this->servizio->dellAlunno($a, $anno) : collect();

            return view('corsi.index', ['corsi' => $corsi, 'anno' => $anno, 'alunno' => $a, 'daFare' => $a && $anno?->is(anno_corrente()) ? $this->servizio->daFare($a) : null, 'anni' => $this->servizio->anniPassati($u)]);
        }
        $classe = $u->dirigenza() ? Classe::correnti()->find($request->integer('classe')) : null;
        $corsi = $classe ? $this->servizio->dellaClasse($classe->id) : $this->servizio->delDocente($u, $anno);

        return view('corsi.index', [
            'corsi' => $corsi, 'anno' => $anno, 'alunno' => null, 'classe' => $classe, 'attese' => $this->servizio->attesePerCorso($corsi),
            'classi' => $u->dirigenza() ? Classe::correnti()->get() : collect(), 'liberi' => $u->dirigenza() && ! $classe ? $this->servizio->liberi()->whereNotIn('id', $corsi->pluck('id')) : collect(),
            'anni' => $this->servizio->anniPassati($u),
        ]);
    }

    public function daFare(Request $request)
    {
        $this->consenti($request->user()->famiglia());
        $a = $this->alunno($request);

        return view('corsi.da-fare', ['alunno' => $a, 'gruppi' => $a ? $this->servizio->daFare($a) : []]);
    }

    public function daCorreggere(Request $request)
    {
        return view('corsi.da-correggere', ['elementi' => $this->servizio->daCorreggere($request->user())]);
    }

    /** Dal registro si arriva al corso della cattedra. */
    public function cattedra(Request $request, Cattedra $cattedra)
    {
        $u = $request->user();
        $this->consenti($cattedra->classe->anno_scolastico_id === anno_corrente()?->id && ($u->dirigenza() || $u->cattedreAttive()->contains('id', $cattedra->id)));

        return $cattedra->sostegno() ? redirect()->route('corsi.index') : redirect()->route('corsi.show', $this->servizio->perCattedra($cattedra));
    }

    // --- Pagine del corso

    public function show(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->vede($u));

        return view('corsi.bacheca', [
            'corso' => $corso, 'gestisce' => $corso->gestisce($u), 'commenta' => $corso->commenta($u),
            'annunci' => $corso->annunci()->with(['autore', 'allegati', ...($u->genitore ? [] : ['messaggi.autore'])])->orderByDesc('in_alto')->orderByDesc('id')->paginate(15),
            'prossimi' => $corso->elementi()->reorder('scadenza')->whereIn('tipo', ['compito', 'quiz'])->where('scadenza', '>=', now())
                ->when(! $corso->insegna($u), fn ($q) => $q->pubblicati())->with('destinatari')->limit(20)->get()->filter(fn ($e) => $e->setRelation('corso', $corso)->vede($u))->take(5),
        ]);
    }

    public function persone(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->vede($u));
        $gestisce = $corso->gestisce($u);

        return view('corsi.persone', [
            'corso' => $corso, 'gestisce' => $gestisce,
            'docenti' => $corso->docenti()->reject(fn ($d) => $d->sostegno && $u->famiglia()),
            // Ai genitori non serve l'elenco dei compagni.
            'alunni' => $u->genitore ? collect() : $corso->alunni(),
            'gruppi' => $gestisce ? $corso->gruppi()->with('alunni')->get() : collect(),
            'docentiScuola' => $gestisce && $corso->libero() ? Docente::with('user')->where('attivo', true)->whereNotNull('user_id')->orderBy('cognome')->get()->mapWithKeys(fn ($d) => [$d->user_id => $d->nominativo]) : collect(),
            'classi' => $gestisce && $corso->libero() ? $this->classiAmmesse($u) : collect(),
        ]);
    }

    public function valutazioni(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->vede($u));
        $docente = ! $u->famiglia();
        $alunni = $docente ? $corso->alunni() : $corso->alunniDi($u);
        $elementi = $corso->elementi()->pubblicati()->daConsegnare()->with(['destinatari', 'consegne' => fn ($q) => $q->with('votoRegistro.classe')->whereIn('alunno_id', $alunni->pluck('id'))])->reorder('pubblicato_il')->get()
            ->each(fn ($e) => $e->setRelation('corso', $corso)->consegne->each->setRelation('elemento', $e));

        return view($docente ? 'corsi.valutazioni' : 'corsi.valutazioni-studente', ['corso' => $corso, 'alunni' => $alunni, 'elementi' => $elementi, 'gestisce' => $corso->gestisce($u)]);
    }

    // --- Impostazioni e corsi liberi

    public function aggiorna(Request $request, Corso $corso)
    {
        $this->consenti($corso->gestisce($request->user()));
        $dati = $request->validate(['titolo' => ($corso->libero() ? 'required' : 'nullable').'|string|max:120', 'descrizione' => 'nullable|string|max:255', 'colore' => 'nullable|integer|between:0,359']);
        $corso->update($dati + ['commenti' => $request->boolean('commenti')]);

        return $this->fatto('Impostazioni salvate.');
    }

    /** Classi che il docente può invitare: le sue; la dirigenza tutte. */
    private function classiAmmesse(User $u): Collection
    {
        return $u->dirigenza() ? Classe::correnti()->get() : $u->cattedreAttive()->pluck('classe')->concat($u->classiCoordinate())->unique('id')->values();
    }

    private function attivitaAmmesse(User $u): Collection
    {
        return Attivita::with('docenti')->where('anno_scolastico_id', anno_corrente()?->id)->whereNull('conclusa_il')->orderBy('titolo')->get()->filter(fn ($a) => $u->dirigenza() || $a->haDocente($u));
    }

    public function crea(Request $request)
    {
        $u = $request->user();
        $this->consenti($u->insegnante() || $u->dirigenza());

        return view('corsi.nuovo', ['classi' => $this->classiAmmesse($u), 'attivita' => $this->attivitaAmmesse($u)]);
    }

    public function salva(Request $request)
    {
        $u = $request->user();
        $this->consenti(($u->insegnante() || $u->dirigenza()) && anno_corrente() !== null);
        $dati = $request->validate(['titolo' => 'required|string|max:120', 'descrizione' => 'nullable|string|max:255', 'classi' => 'nullable|array', 'classi.*' => 'integer', 'attivita_id' => 'nullable|integer']);
        $classi = array_map(intval(...), $dati['classi'] ?? []);
        $this->consenti(! array_diff($classi, $this->classiAmmesse($u)->pluck('id')->all()));
        $this->consenti(empty($dati['attivita_id']) || $this->attivitaAmmesse($u)->contains('id', (int) $dati['attivita_id']));
        $corso = DB::transaction(function () use ($dati, $classi, $u) {
            $c = Corso::create(['tipo' => 'libero', 'anno_scolastico_id' => anno_corrente()->id, 'autore_id' => $u->id, 'titolo' => $dati['titolo'], 'descrizione' => $dati['descrizione'] ?? null, 'attivita_id' => $dati['attivita_id'] ?? null, 'commenti' => true]);
            $c->persone()->create(['user_id' => $u->id, 'ruolo' => 'docente']);
            $c->classi()->sync($classi);

            return $c;
        });

        return $this->fatto('Corso creato. Da qui puoi aggiungere colleghi e singoli studenti.', 'corsi.persone', $corso);
    }

    /** Aggiunge a un corso libero un collega, una classe o uno studente. */
    public function aggiungiPersona(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->gestisce($u) && $corso->libero());
        $dati = $request->validate(['user_id' => 'nullable|integer', 'ruolo' => 'required_with:user_id|in:docente,partecipante', 'classi' => 'nullable|array', 'classi.*' => 'integer', 'studente' => 'nullable|string|max:120']);
        if (! empty($dati['user_id'])) {
            $collega = User::findOrFail($dati['user_id']);
            abort_unless($collega->docente?->attivo && $collega->attivo, 422, 'Il docente scelto non è in servizio.');
            if ((int) $collega->id !== $u->id) {
                $corso->persone()->updateOrCreate(['user_id' => $collega->id], ['ruolo' => $dati['ruolo']]);
                $this->servizio->avvisa([$collega->id], 'Classe virtuale: '.$corso->nome, 'Sei stato aggiunto al corso.', route('corsi.show', $corso));
            }

            return $this->fatto('Docente aggiunto.');
        }
        if (! empty($dati['classi'])) {
            $this->consenti(! array_diff(array_map(intval(...), $dati['classi']), $this->classiAmmesse($u)->pluck('id')->all()));
            $corso->classi()->syncWithoutDetaching($dati['classi']);

            return $this->fatto('Classi aggiunte.');
        }
        if (! empty($dati['studente'])) {
            $trovati = Alunno::with('iscrizioneCorrente.classe')->whereHas('iscrizioneCorrente')->where(function ($q) use ($dati) {
                foreach (preg_split('/\s+/', trim($dati['studente'])) as $p) {
                    $q->where(fn ($w) => $w->where('cognome', 'like', "%$p%")->orWhere('nome', 'like', "%$p%"));
                }
            })->limit(60)->get()->filter(fn ($a) => $u->vedeAlunno($a));
            if ($trovati->count() !== 1) {
                throw ValidationException::withMessages(['studente' => $trovati->isEmpty() ? 'Nessuno studente trovato fra quelli delle tue classi.' : 'Più studenti corrispondono: scrivi cognome e nome. '.$trovati->take(6)->map(fn ($a) => $a->nominativo.' ('.$a->classe?->nome.')')->join(', ').'.']);
            }
            $corso->persone()->firstOrCreate(['alunno_id' => $trovati->first()->id], ['ruolo' => 'studente']);

            return $this->fatto($trovati->first()->nominativo.' aggiunto al corso.');
        }

        return back()->withErrors('Scegli chi aggiungere.');
    }

    public function togliPersona(Request $request, Corso $corso)
    {
        $u = $request->user();
        $this->consenti($corso->gestisce($u) && $corso->libero());
        $dati = $request->validate(['persona' => 'nullable|integer', 'classe' => 'nullable|integer']);
        if (! empty($dati['classe'])) {
            $corso->classi()->detach($dati['classe']);

            return $this->fatto('Classe tolta dal corso. Le consegne già fatte restano.');
        }
        $p = $corso->persone()->findOrFail($dati['persona'] ?? 0);
        if ($p->ruolo === 'docente' && $corso->persone()->where('ruolo', 'docente')->count() < 2) {
            return back()->withErrors('Il corso deve avere almeno un docente.');
        }
        $p->delete();

        return $p->user_id === $u->id ? $this->fatto('Hai lasciato il corso.', 'corsi.index') : $this->fatto('Tolto dal corso.');
    }

    public function archivia(Request $request, Corso $corso)
    {
        $this->consenti($corso->insegna($request->user()) && $corso->libero() && $corso->anno_scolastico_id === anno_corrente()?->id);
        $corso->update(['archiviato_il' => $corso->archiviato_il ? null : now()]);

        return $this->fatto($corso->archiviato_il ? 'Corso archiviato: si può solo consultare.' : 'Corso riaperto.');
    }

    /** Un corso libero si elimina solo finché nessuno ha consegnato nulla. */
    public function elimina(Request $request, Corso $corso)
    {
        $this->consenti($corso->gestisce($request->user()) && $corso->libero());
        if (Consegna::whereIn('elemento_id', $corso->elementi()->reorder()->select('id'))->where('stato', '!=', 'bozza')->exists()) {
            return back()->withErrors('Nel corso ci sono già lavori degli studenti: puoi archiviarlo, non eliminarlo.');
        }
        $this->servizio->eliminaCorso($corso);

        return $this->fatto('Corso eliminato.', 'corsi.index');
    }

    // --- Gruppi di lavoro

    private function datiGruppo(Request $request, Corso $corso): array
    {
        $this->consenti($corso->gestisce($request->user()));
        $dati = $request->validate(['nome' => 'required|string|max:60', 'alunni' => 'required|array', 'alunni.*' => 'integer'], ['alunni.required' => 'Scegli almeno uno studente.']);
        abort_if(array_diff(array_map(intval(...), $dati['alunni']), $corso->alunni()->pluck('id')->all()), 422, 'Uno studente scelto non è nel corso.');

        return $dati;
    }

    public function creaGruppo(Request $request, Corso $corso)
    {
        $dati = $this->datiGruppo($request, $corso);
        $corso->gruppi()->create(['nome' => $dati['nome']])->alunni()->sync($dati['alunni']);

        return $this->fatto('Gruppo creato.');
    }

    public function aggiornaGruppo(Request $request, Gruppo $gruppo)
    {
        $dati = $this->datiGruppo($request, $gruppo->corso);
        $gruppo->update(['nome' => $dati['nome']]);
        $gruppo->alunni()->sync($dati['alunni']);

        return $this->fatto('Gruppo aggiornato.');
    }

    public function eliminaGruppo(Request $request, Gruppo $gruppo)
    {
        $this->consenti($gruppo->corso->gestisce($request->user()));
        if ($gruppo->corso->elementi()->whereHas('destinatari', fn ($q) => $q->where('gruppo_id', $gruppo->id))->exists()) {
            return back()->withErrors('Al gruppo sono assegnati materiali o compiti: cambia prima i destinatari.');
        }
        $gruppo->delete();

        return $this->fatto('Gruppo eliminato.');
    }
}
