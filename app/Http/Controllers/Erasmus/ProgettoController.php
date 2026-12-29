<?php

namespace App\Http\Controllers\Erasmus;

use App\Http\Controllers\Controller;
use App\Models\Classe;
use App\Models\Erasmus\AlunnoEtwinning;
use App\Models\Erasmus\Mobilita;
use App\Models\Erasmus\Partner;
use App\Models\Erasmus\Progetto;
use App\Models\Erasmus\Scadenza;
use App\Models\Erasmus\Spesa;
use App\Models\Sito\Minisito;
use App\Models\User;
use App\Services\Erasmus\Contributo;
use App\Services\Erasmus\Regole;
use App\Services\EsportaTabella;
use App\Services\Notifiche;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Progetti: dati, partner, gruppo, scadenze, conti e studenti eTwinning. */
class ProgettoController extends Controller
{
    /** Personale che può far parte di un progetto. */
    private function personale(bool $docenti = false)
    {
        return User::where('attivo', true)->whereIn('ruolo', $docenti ? ['docente', 'vicedirigente'] : ['dirigente', 'vicedirigente', 'docente', 'dsga', 'segreteria', 'ata'])->orderBy('cognome')->orderBy('nome')->get()->pluck('nominativo', 'id');
    }

    private function dati(Request $request): array
    {
        return $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Progetto::TIPI))], 'titolo' => 'required|string|max:200', 'codice' => 'nullable|string|max:60', 'cup' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{15}$/'],
            'stato' => ['required', Rule::in(array_keys(Progetto::STATI))], 'inizio' => 'nullable|date|required_with:fine', 'fine' => 'nullable|date|after_or_equal:inizio', 'contributo' => 'nullable|numeric|min:0|max:9999999',
            'descrizione' => 'nullable|string|max:5000', 'obiettivi' => 'nullable|string|max:5000', 'twinspace' => 'nullable|url:https,http|max:300',
            'minisito_id' => ['nullable', 'integer', Rule::exists('minisiti', 'id')], 'referente_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereIn('ruolo', ['docente', 'vicedirigente', 'dirigente'])],
        ], ['cup.regex' => 'Il CUP ha 15 lettere e numeri.']);
    }

    private function form(Progetto $p)
    {
        return view('erasmus.progetti.form', ['p' => $p, 'docenti' => $this->personale(true), 'minisiti' => modulo('sito') ? Minisito::orderBy('nome')->pluck('nome', 'id') : collect()]);
    }

    public function create(Request $request)
    {
        return $this->form(new Progetto(['tipo' => isset(Progetto::TIPI[$request->query('tipo')]) ? $request->query('tipo') : 'ka122', 'stato' => 'idea', 'referente_id' => $request->user()->docente ? $request->user()->id : null]));
    }

    public function store(Request $request, Regole $regole)
    {
        $dati = $this->dati($request);
        $p = DB::transaction(function () use ($dati, $request, $regole) {
            $p = Progetto::create($dati + ['autore_id' => $request->user()->id]);
            foreach ($regole->scadenze($p) as $i => $s) {
                $p->scadenze()->create(['titolo' => $s[0], 'nota' => $s[1], 'scade_il' => $s[2] ?? null, 'ordine' => $i + 1]);
            }

            return $p;
        });

        return $this->fatto('Progetto creato. Ho preparato l\'elenco delle cose da fare: aggiungi le date e togli quelle che non servono.', 'erasmus.progetti.show', $p);
    }

    public function show(Request $request, Progetto $progetto, Contributo $contributo, string $scheda = 'riepilogo')
    {
        $u = $request->user();
        $this->consenti($progetto->vede($u));
        $schede = $progetto->etwinning() ? ['riepilogo', 'partner', 'studenti', 'qualita', 'documenti'] : ['riepilogo', 'partner', 'selezioni', 'mobilita', 'conti', 'documenti'];
        abort_unless(in_array($scheda, $schede, true), 404);
        $progetto->load(['persone', 'partner', 'referente', 'minisito']);
        $contabilita = $progetto->contabilita($u);
        $this->consenti($scheda !== 'conti' || $contabilita);
        $altro = match ($scheda) {
            'riepilogo' => ['scadenze' => $progetto->scadenze()->with('responsabile')->get()],
            'partner' => ['personale' => $this->personale()],
            'selezioni' => ['avvisi' => $progetto->avvisi()->withCount(['candidature' => fn ($q) => $q->valide()])->get()],
            'mobilita' => ['mobilita' => $progetto->mobilita()->with('partner')->withCount('partecipanti')->get(), 'conto' => $contabilita ? $contributo->progetto($progetto) : null],
            'conti' => ['conto' => $contributo->progetto($progetto), 'spese' => $progetto->spese()->with('mobilita')->get()],
            'documenti' => ['documenti' => $progetto->documenti()->with(['autore', 'soggetto'])->get()],
            'studenti' => ['studenti' => $progetto->alunni()->with(['alunno.iscrizioneCorrente.classe', 'rispondente'])->get()->sortBy('alunno.nominativo'), 'classi' => Classe::correnti()->get()],
            'qualita' => ['riconoscimenti' => $progetto->riconoscimenti()->with('user')->get()],
        };

        return view('erasmus.progetti.show', $altro + ['p' => $progetto, 'scheda' => $scheda, 'schede' => $contabilita ? $schede : array_diff($schede, ['conti']), 'gestisce' => $progetto->gestisce($u), 'contabilita' => $contabilita]);
    }

    public function edit(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->gestisce($request->user()));

        return $this->form($progetto);
    }

    public function update(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->gestisce($request->user()));
        $dati = $this->dati($request);
        if (($dati['tipo'] === 'etwinning') !== $progetto->etwinning() && ($progetto->mobilita()->exists() || $progetto->avvisi()->exists() || $progetto->alunni()->exists())) {
            return back()->withInput()->withErrors(['tipo' => 'Il progetto ha già dati: non può passare da Erasmus+ a eTwinning o viceversa.']);
        }
        $progetto->update($dati);

        return $this->fatto('Progetto salvato.', 'erasmus.progetti.show', $progetto);
    }

    public function destroy(Request $request, Progetto $progetto)
    {
        $this->consenti($request->user()->gestisceErasmus());
        if ($progetto->mobilita()->exists() || $progetto->avvisi()->exists() || $progetto->documenti()->exists() || $progetto->spese()->exists() || $progetto->alunni()->exists()) {
            return back()->withErrors('Il progetto contiene già dati e va conservato: cambia lo stato in "Concluso" o "Non finanziato".');
        }
        $progetto->delete();

        return $this->fatto('Progetto eliminato.', 'erasmus.index');
    }

    public function persone(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->gestisce($request->user()));
        $dati = $request->validate(['squadra' => 'nullable|array', 'commissione' => 'nullable|array', 'squadra.*' => 'integer', 'commissione.*' => 'integer']);
        $ammessi = $this->personale();
        DB::transaction(function () use ($progetto, $dati, $ammessi) {
            $progetto->persone()->detach();
            foreach (array_keys(Progetto::SQUADRA) as $ruolo) {
                foreach (array_unique($dati[$ruolo] ?? []) as $id) {
                    if ($ammessi->has($id)) {
                        $progetto->persone()->attach($id, ['ruolo' => $ruolo]);
                    }
                }
            }
        });

        return $this->fatto('Persone salvate.');
    }

    private function datiPartner(Request $request): array
    {
        return $request->validate(['nome' => 'required|string|max:200', 'ruolo' => ['required', Rule::in(array_keys(Partner::RUOLI))], 'paese' => ['required', Rule::in(array_keys(config('erasmus.paesi')))], 'citta' => 'nullable|string|max:120',
            'oid' => ['nullable', 'regex:/^E\d{8}$/i'], 'referente' => 'nullable|string|max:160', 'email' => 'nullable|email|max:160', 'telefono' => 'nullable|string|max:40'], ['oid.regex' => 'L\'OID è una E seguita da 8 cifre.']);
    }

    public function partner(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->gestisce($request->user()));
        $progetto->partner()->create($this->datiPartner($request));

        return $this->fatto('Partner aggiunto.');
    }

    public function aggiornaPartner(Request $request, Partner $partner)
    {
        $this->consenti($partner->progetto->gestisce($request->user()));
        $partner->update($this->datiPartner($request));

        return $this->fatto('Partner salvato.');
    }

    public function eliminaPartner(Request $request, Partner $partner)
    {
        $this->consenti($partner->progetto->gestisce($request->user()));
        if (Mobilita::where('partner_id', $partner->id)->exists()) {
            return back()->withErrors('Il partner ospita una mobilità: prima va cambiata quella.');
        }
        $partner->delete();

        return $this->fatto('Partner tolto.');
    }

    // --- Cose da fare

    private function datiScadenza(Request $request): array
    {
        $dati = $request->validate(['titolo' => 'required|string|max:200', 'nota' => 'nullable|string|max:500', 'scade_il' => 'nullable|date', 'responsabile_id' => 'nullable|integer|exists:users,id', 'fatta_il' => 'nullable|date|before_or_equal:today', 'estremi' => 'nullable|string|max:200']);
        if (($dati['responsabile_id'] ?? null) && ! $this->personale()->has($dati['responsabile_id'])) {
            unset($dati['responsabile_id']);
        }

        return $dati;
    }

    public function scadenza(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->contabilita($request->user()));
        $progetto->scadenze()->create($this->datiScadenza($request) + ['ordine' => (int) $progetto->scadenze()->max('ordine') + 1]);

        return $this->fatto('Aggiunta alle cose da fare.');
    }

    public function aggiornaScadenza(Request $request, Scadenza $scadenza)
    {
        $this->consenti($scadenza->progetto->contabilita($request->user()));
        if ($request->boolean('fatta')) {
            $scadenza->update(['fatta_il' => today()]);

            return $this->fatto('Segnata come fatta.');
        }
        $scadenza->fill($this->datiScadenza($request));
        if ($scadenza->isDirty('scade_il')) {
            $scadenza->avvisata = null;
        }
        $scadenza->save();

        return $this->fatto('Salvato.');
    }

    public function eliminaScadenza(Request $request, Scadenza $scadenza)
    {
        $this->consenti($scadenza->progetto->contabilita($request->user()));
        $scadenza->delete();

        return $this->fatto('Tolta dalle cose da fare.');
    }

    // --- Conti

    private function datiSpesa(Request $request, Progetto $p): array
    {
        return $request->validate(['voce' => ['required', Rule::in(array_keys(Spesa::VOCI))], 'descrizione' => 'required|string|max:200', 'beneficiario' => 'nullable|string|max:160', 'documento' => 'nullable|string|max:120', 'data' => 'required|date', 'importo' => 'required|numeric|min:0.01|max:999999',
            'mobilita_id' => ['nullable', 'integer', Rule::exists('erasmus_mobilita', 'id')->where('progetto_id', $p->id)]]);
    }

    public function spesa(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->contabilita($request->user()));
        $progetto->spese()->create($this->datiSpesa($request, $progetto) + ['autore_id' => $request->user()->id]);

        return $this->fatto('Spesa registrata.');
    }

    public function aggiornaSpesa(Request $request, Spesa $spesa)
    {
        $this->consenti($spesa->progetto->contabilita($request->user()));
        $spesa->update($this->datiSpesa($request, $spesa->progetto));

        return $this->fatto('Spesa salvata.');
    }

    public function eliminaSpesa(Request $request, Spesa $spesa)
    {
        $this->consenti($spesa->progetto->contabilita($request->user()));
        $spesa->delete();

        return $this->fatto('Spesa eliminata.');
    }

    public function esporta(Request $request, Progetto $progetto, string $cosa, string $formato, EsportaTabella $esporta, Contributo $contributo)
    {
        $this->consenti($progetto->contabilita($request->user()));
        $g = fn ($d) => $d?->format('d/m/Y');
        $e = fn ($n) => number_format((float) $n, 2, ',', '');
        if ($cosa === 'spese') {
            return $esporta->risposta($formato, "Spese - {$progetto->titolo}", ['Data', 'Voce', 'Descrizione', 'Beneficiario', 'Documento', 'Mobilità', 'Importo'],
                $progetto->spese()->with('mobilita')->get()->map(fn ($s) => [$g($s->data), Spesa::VOCI[$s->voce], $s->descrizione, $s->beneficiario, $s->documento, $s->mobilita?->titolo, $e($s->importo)]));
        }
        if ($cosa === 'conti') {
            return $esporta->risposta($formato, "Contributo e spese - {$progetto->titolo}", ['Voce', 'Contributo previsto', 'Speso'],
                collect($contributo->progetto($progetto)['voci'])->map(fn ($v, $k) => [Spesa::VOCI[$k], $e($v['previsto']), $e($v['speso'])])->values());
        }
        // I dati che servono per inserire le mobilità nel sistema europeo.
        $righe = $progetto->mobilita()->where('stato', '!=', 'annullata')->with(['partner', 'partecipanti.alunno', 'partecipanti.user'])->get()->flatMap(fn ($m) => $m->partecipanti->sortBy('nominativo')->map(function ($p) use ($m, $g, $contributo) {
            $chi = $p->alunno ?? $p->user?->docente;

            return [Mobilita::TIPI[$m->tipo][0], $m->titolo, $p->alunno?->cognome ?? $p->user?->cognome ?? $p->nome, $p->alunno?->nome ?? $p->user?->nome, $g($chi?->data_nascita), $chi?->sesso, $p->alunno?->email ?? $p->user?->email, $p::RUOLI[$p->ruolo], $m->partner?->nome, $m->partner?->oid, config("erasmus.paesi.{$m->paese}.0"), $m->citta,
                $g($m->dal), $g($m->al), $m->giorni_viaggio, $contributo->giorni($m), config("erasmus.viaggio.{$m->distanza}.0"), $m->verde ? 'Sì' : 'No', $p->minori_opportunita ? 'Sì' : 'No', $g($p->rapporto_il)];
        }))->values();

        return $esporta->risposta($formato, "Partecipanti - {$progetto->titolo}", ['Attività', 'Mobilità', 'Cognome', 'Nome', 'Nascita', 'Sesso', 'Email', 'Ruolo', 'Ente ospitante', 'OID', 'Paese', 'Città', 'Inizio', 'Fine', 'Giorni di viaggio', 'Giorni pagati', 'Distanza', 'Viaggio verde', 'Minori opportunità', 'Rapporto inviato'], $righe);
    }

    // --- eTwinning

    public function autovalutazione(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->gestisce($request->user()));
        $chiavi = array_keys(Regole::CRITERI_ETWINNING);
        $dati = $request->validate(['punti' => 'nullable|array:'.implode(',', $chiavi), 'punti.*' => 'nullable|integer|between:0,5', 'note' => 'nullable|array:'.implode(',', $chiavi), 'note.*' => 'nullable|string|max:1000']);
        $progetto->update(['autovalutazione' => $dati]);

        return $this->fatto('Autovalutazione salvata.');
    }

    public function studenti(Request $request, Progetto $progetto, Notifiche $notifiche)
    {
        $this->consenti($progetto->gestisce($request->user()) && $progetto->etwinning());
        $dati = $request->validate(['classe_id' => 'required|integer', 'alunni' => 'nullable|array', 'alunni.*' => 'integer']);
        $classe = Classe::correnti()->findOrFail($dati['classe_id']);
        $alunni = $classe->alunniIl()->when($dati['alunni'] ?? null, fn ($c, $ids) => $c->whereIn('id', $ids));
        $nuovi = $alunni->whereNotIn('id', $progetto->alunni()->pluck('alunno_id'));
        $nuovi->each(fn ($a) => $progetto->alunni()->create(['alunno_id' => $a->id]));
        $nuovi->load('genitori');
        $notifiche->invia($nuovi->flatMap(fn ($a) => $a->maggiorenne() ? [$a->user_id] : $a->genitori->pluck('user_id'))->filter(), 'erasmus', 'Consenso per eTwinning', "Serve una risposta per il progetto \"{$progetto->titolo}\".", route('erasmus.mie'));

        return $this->fatto($nuovi->count() === 1 ? '1 studente aggiunto: il consenso è stato chiesto alla famiglia.' : "{$nuovi->count()} studenti aggiunti: il consenso è stato chiesto alle famiglie.");
    }

    public function togliStudente(Request $request, AlunnoEtwinning $iscrizione)
    {
        $this->consenti($iscrizione->progetto->gestisce($request->user()));
        $iscrizione->delete();

        return $this->fatto('Studente tolto dal progetto.');
    }
}
