<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\Attestato;
use App\Models\Attivita;
use App\Models\Aula;
use App\Models\Chiusura;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\GruppoAttivita;
use App\Models\Incontro;
use App\Models\Modello;
use App\Services\CopieProtocollate;
use App\Services\EsportaTabella;
use App\Services\OccupazioneAule;
use App\Services\Protocollo;
use App\Services\ScuolaLavoro;
use App\Services\Sito;
use App\Support\Segnaposto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AttivitaController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $anno = anno_corrente()?->id;
        if ($u->famiglia()) {
            return view('attivita.famiglia', ['alunni' => $u->alunniSeguiti()->map(fn ($a) => [
                'alunno' => $a,
                'attivita' => Attivita::with(['referente', 'gruppi', 'alunni', 'incontri.aula', 'incontri.presenze'])->where('anno_scolastico_id', $anno)->whereRelation('alunni', 'alunni.id', $a->id)->orderBy('dal')->get(),
                'attestati' => Attestato::with(['attivita', 'annoScolastico'])->where('alunno_id', $a->id)->whereNull('annullato_il')->latest('emesso_il')->get(),
            ])]);
        }
        $classi = $u->classiCoordinate();

        return view('attivita.index', [
            'attivita' => Attivita::with(['referente', 'docenti'])->withCount(['alunni', 'incontri', 'attestati'])->where('anno_scolastico_id', $anno)
                ->when(! $u->gestione(), fn ($q) => $q->where(fn ($w) => $w->where('referente_id', $u->docente?->id ?? 0)->orWhereRelation('docenti', 'docenti.id', $u->docente?->id ?? 0)))
                ->orderByRaw('conclusa_il is not null')->orderBy('dal')->get(),
            // Il coordinatore vede gli attestati degli studenti delle sue classi, il dirigente tutti.
            'attestati' => $classi->isEmpty() && ! $u->dirigente() ? collect() : Attestato::with(['attivita', 'alunno.iscrizioneCorrente.classe'])->where('anno_scolastico_id', $anno)->whereNull('annullato_il')
                ->when(! $u->dirigente(), fn ($q) => $q->whereHas('alunno.iscrizioneCorrente', fn ($w) => $w->whereIn('classe_id', $classi->pluck('id'))))->latest('numero')->limit(200)->get(),
        ]);
    }

    private function modulo(Attivita $a)
    {
        return view('attivita.form', ['attivita' => $a, 'docenti' => Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo])]);
    }

    public function create()
    {
        return $this->modulo(new Attivita(['dal' => today(), 'al' => anno_corrente()?->fine, 'soglia' => 75]));
    }

    public function edit(Request $request, Attivita $attivita)
    {
        $this->consenti($attivita->gestisce($request->user()));

        return $this->modulo($attivita);
    }

    private function salva(Request $request, Attivita $a): Attivita
    {
        $gestione = $request->user()->gestione();
        $dati = $request->validate([
            'titolo' => 'required|string|max:150', 'categoria' => 'nullable|string|max:60', 'descrizione' => 'nullable|string|max:50000',
            'referente_id' => [$gestione ? 'required' : 'exclude', 'exists:docenti,id'], 'docenti' => 'nullable|array', 'docenti.*' => 'exists:docenti,id',
            'dal' => 'required|date', 'al' => 'required|date|after_or_equal:dal', 'luogo' => 'nullable|string|max:120', 'ore_previste' => 'nullable|integer|between:1,1000', 'soglia' => 'required|integer|between:0,100',
            'fsl_modo' => ['nullable', Rule::in(array_keys(Attivita::FSL))], 'fsl_ore' => 'exclude_unless:fsl_modo,forfait|required|integer|between:1,500',
        ], ['fsl_ore.required' => 'Scrivi quante ore di scuola-lavoro dà l\'attività.']);
        $dati += ['fsl_modo' => null, 'fsl_ore' => null];
        $a->fill(array_diff_key($dati, ['docenti' => 1]) + (app(Sito::class)->attivo() ? ['sul_sito' => $request->boolean('sul_sito')] : []))->save();
        $a->docenti()->sync(array_diff($dati['docenti'] ?? [], [$a->referente_id]));

        return $a;
    }

    public function store(Request $request)
    {
        abort_unless(anno_corrente(), 422, 'Definire l\'anno scolastico corrente.');

        return $this->fatto('Attività creata: ora aggiungi gli studenti.', 'attivita.show', $this->salva($request, new Attivita(['anno_scolastico_id' => anno_corrente()->id])));
    }

    public function update(Request $request, Attivita $attivita)
    {
        $this->consenti($attivita->gestisce($request->user()));

        return $this->fatto('Attività aggiornata.', 'attivita.show', $this->salva($request, $attivita));
    }

    public function destroy(Request $request, Attivita $attivita)
    {
        $this->consenti($request->user()->gestione());
        if (($attivita->fsl_modo === 'forfait' && $attivita->fsl_confermata_il) || Attestato::where('attivita_id', $attivita->id)->exists() || $attivita->incontri()->whereNotNull('registrato_il')->exists()) {
            return back()->withErrors('Ci sono presenze, attestati o ore di scuola-lavoro già registrati: segna l\'attività come conclusa invece di eliminarla.');
        }
        $attivita->delete();

        return $this->fatto('Attività eliminata.', 'attivita.index');
    }

    public function show(Request $request, Attivita $attivita)
    {
        $u = $request->user();
        $this->consenti($attivita->gestisce($u) || $attivita->haDocente($u));
        $attivita->load(['referente', 'docenti', 'gruppi', 'alunni.iscrizioneCorrente.classe', 'incontri.gruppo', 'incontri.aula', 'incontri.docente', 'attestati.protocolli', 'oreFsl']);
        $gestisce = $attivita->gestisce($u);

        return view('attivita.show', [
            'attivita' => $attivita, 'gestisce' => $gestisce, 'emette' => $attivita->emette($u), 'frequenze' => $attivita->frequenze(), 'attestati' => $attivita->attestati->filter(fn ($x) => $x->visibileA($u))->keyBy('alunno_id'),
            'aule' => Aula::where('attiva', true)->orderBy('nome')->pluck('nome', 'id'), 'modelli' => Modello::generali('attestato')->pluck('nome', 'id'),
            // Si iscrivono solo studenti delle classi della scuola.
            'classi' => $gestisce ? Classe::correnti()->get()->map(fn ($c) => ['nome' => $c->nome, 'alunni' => $this->iscritti()->whereHas('iscrizioneCorrente', fn ($q) => $q->where('classe_id', $c->id))->whereNotIn('id', $attivita->alunni->pluck('id'))->orderBy('cognome')->orderBy('nome')->get()]) : collect(),
        ]);
    }

    private function iscritti()
    {
        return Alunno::whereHas('iscrizioneCorrente', fn ($q) => $q->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', today()->format('Y-m-d'))));
    }

    // --- Studenti e gruppi

    public function aggiungiGruppo(Request $request, Attivita $attivita)
    {
        $this->consenti($attivita->gestisce($request->user()));
        $attivita->gruppi()->create($request->validate(['nome' => ['required', 'string', 'max:60', Rule::unique('attivita_gruppi')->where('attivita_id', $attivita->id)]]));

        return $this->fatto('Gruppo creato.');
    }

    public function eliminaGruppo(Request $request, Attivita $attivita, GruppoAttivita $gruppo)
    {
        $this->consenti($attivita->gestisce($request->user()) && $gruppo->attivita_id === $attivita->id);
        if ($attivita->incontri()->where('gruppo_id', $gruppo->id)->exists()) {
            return back()->withErrors('Il gruppo ha incontri in calendario.');
        }
        $gruppo->delete();

        return $this->fatto('Gruppo eliminato: i suoi studenti restano iscritti.');
    }

    public function iscrivi(Request $request, Attivita $attivita)
    {
        $this->consenti($attivita->gestisce($request->user()));
        $dati = $request->validate(['alunni' => 'required|array', 'alunni.*' => 'integer', 'gruppo_id' => ['nullable', Rule::exists('attivita_gruppi', 'id')->where('attivita_id', $attivita->id)]], ['alunni.required' => 'Scegli almeno uno studente.']);
        $ids = $this->iscritti()->whereIn('id', $dati['alunni'])->pluck('id');
        if ($ids->count() !== count(array_unique($dati['alunni']))) {
            throw ValidationException::withMessages(['alunni' => 'Si possono iscrivere solo studenti delle classi di quest\'anno.']);
        }
        $attivita->alunni()->syncWithoutDetaching($ids->mapWithKeys(fn ($id) => [$id => ['gruppo_id' => $dati['gruppo_id'] ?? null]])->all());
        $attivita->allineaFsl();

        return $this->fatto($ids->count().' studenti iscritti.');
    }

    public function sposta(Request $request, Attivita $attivita, Alunno $alunno)
    {
        $this->consenti($attivita->gestisce($request->user()));
        $dati = $request->validate(['gruppo_id' => ['nullable', Rule::exists('attivita_gruppi', 'id')->where('attivita_id', $attivita->id)], 'ritirato_il' => 'nullable|date']);
        $attivita->alunni()->updateExistingPivot($alunno->id, ['gruppo_id' => $dati['gruppo_id'] ?? null, 'ritirato_il' => $dati['ritirato_il'] ?? null]);
        $attivita->allineaFsl();

        return $this->fatto('Iscrizione aggiornata.');
    }

    public function rimuovi(Request $request, Attivita $attivita, Alunno $alunno)
    {
        $this->consenti($attivita->gestisce($request->user()));
        if (DB::table('attivita_presenze')->where('alunno_id', $alunno->id)->whereIn('incontro_id', $attivita->incontri()->reorder()->select('id'))->exists()) {
            return back()->withErrors('Lo studente ha già presenze registrate: indica la data di ritiro.');
        }
        $attivita->alunni()->detach($alunno->id);
        $attivita->allineaFsl();

        return $this->fatto('Studente rimosso.');
    }

    // --- Incontri e presenze

    public function aggiungiIncontri(Request $request, Attivita $attivita, OccupazioneAule $occupazione)
    {
        $this->consenti($attivita->gestisce($request->user()) || $attivita->haDocente($request->user()));
        $dati = $this->validaIncontro($request, $attivita) + $request->validate(['ripeti' => 'nullable|integer|between:1,40']);
        $giorno = Carbon::parse($dati['data']);
        $errori = $nuovi = [];
        $volte = (int) ($dati['ripeti'] ?? 1);
        for ($i = 0; $i < $volte; $i++, $giorno->addWeek()) {
            // Un incontro già svolto si registra com'è avvenuto: niente controllo dell'aula e, se è uno solo, nemmeno delle chiusure.
            $svolto = $giorno < today();
            if ($giorno > $attivita->al || (Chiusura::sospesa($giorno) && ! ($svolto && $volte === 1))) {
                continue;
            }
            if (! $svolto && $e = $occupazione->conflitto($dati['aula_id'] ?? null, $giorno, $dati['inizio'], $dati['fine'])) {
                $errori[] = $e;
            } else {
                $nuovi[] = ['data' => $giorno->copy()] + array_diff_key($dati, ['ripeti' => 1]);
            }
        }
        $anticipata = $nuovi && $nuovi[0]['data'] < $attivita->dal;
        $creati = DB::transaction(function () use ($attivita, $nuovi, $anticipata) {
            if ($anticipata) {
                $attivita->update(['dal' => $nuovi[0]['data']]);
            }

            return array_map(fn ($n) => $attivita->incontri()->create($n), $nuovi);
        });
        $messaggio = (count($creati) === 1 ? 'Un incontro aggiunto.' : count($creati).' incontri aggiunti.').($anticipata ? ' L\'attività ora inizia il '.$attivita->dal->format('d/m/Y').'.' : '');
        // Di un solo incontro già svolto si registrano subito le presenze.
        $r = count($creati) === 1 && $creati[0]->data < today() ? $this->fatto($messaggio, 'attivita.incontro', $creati[0]) : $this->fatto($messaggio);

        return $errori ? $r->withErrors($errori) : $r;
    }

    private function validaIncontro(Request $request, Attivita $a): array
    {
        // Si possono aggiungere incontri precedenti alla creazione dell'attività, dal 1° settembre o dall'inizio delle lezioni.
        $inizio = $a->annoScolastico->inizio;
        $primo = $a->dal->copy()->min($inizio)->min($inizio->copy()->setDate($inizio->year, 9, 1));

        return $request->validate([
            'data' => ['required', 'date', 'after_or_equal:'.$primo->format('Y-m-d'), 'before_or_equal:'.$a->al->format('Y-m-d')], 'inizio' => 'required|date_format:H:i', 'fine' => 'required|date_format:H:i|after:inizio',
            'gruppo_id' => ['nullable', Rule::exists('attivita_gruppi', 'id')->where('attivita_id', $a->id)], 'aula_id' => 'nullable|exists:aule,id', 'argomento' => 'nullable|string|max:500',
        ], ['data.after_or_equal' => 'La data deve appartenere all\'anno scolastico (dal '.$primo->format('d/m/Y').').', 'data.before_or_equal' => 'L\'attività finisce il '.$a->al->format('d/m/Y').': per aggiungere incontri successivi cambia prima la data di fine.']);
    }

    public function incontro(Request $request, Incontro $incontro)
    {
        $a = $incontro->attivita;
        $this->consenti($a->gestisce($request->user()) || $a->haDocente($request->user()));

        return view('attivita.incontro', ['incontro' => $incontro->load(['presenze', 'gruppo', 'aula']), 'attivita' => $a, 'alunni' => $a->alunni()->with('iscrizioneCorrente.classe')->get()->filter(fn ($x) => $incontro->riguarda($x)), 'puoFirmare' => $a->haDocente($request->user()) || $request->user()->dirigenza()]);
    }

    public function presenze(Request $request, Incontro $incontro)
    {
        $u = $request->user();
        $a = $incontro->attivita;
        $this->consenti(($a->haDocente($u) || $u->dirigenza()) && ! $a->conclusa_il);
        $dati = $request->validate(['argomento' => 'required|string|max:500', 'presenti' => 'nullable|array', 'minuti' => 'nullable|array', 'minuti.*' => ['nullable', 'integer', 'between:1,'.$incontro->minuti]]);
        if ($incontro->data > today()) {
            return back()->withErrors('Le presenze si registrano dal giorno dell\'incontro.');
        }
        DB::transaction(function () use ($incontro, $a, $dati, $u) {
            foreach ($a->alunni as $alunno) {
                if ($incontro->riguarda($alunno)) {
                    $presente = isset($dati['presenti'][$alunno->id]);
                    $incontro->presenze()->updateOrCreate(['alunno_id' => $alunno->id], ['minuti' => $presente ? ($dati['minuti'][$alunno->id] ?? $incontro->minuti) : 0]);
                }
            }
            $incontro->update(['argomento' => $dati['argomento'], 'registrato_il' => now(), 'docente_id' => $incontro->docente_id ?? $u->docente?->id]);
        });

        return $this->fatto('Presenze registrate.', 'attivita.show', $a);
    }

    public function eliminaIncontro(Request $request, Incontro $incontro)
    {
        $this->consenti($incontro->attivita->gestisce($request->user()) || $incontro->attivita->haDocente($request->user()));
        if ($incontro->registrato_il) {
            return back()->withErrors('L\'incontro ha le presenze registrate e non si può eliminare.');
        }
        $incontro->delete();

        return $this->fatto('Incontro eliminato.');
    }

    /** Registro delle presenze dell'attività. */
    public function esporta(Request $request, Attivita $attivita, string $formato, EsportaTabella $esporta)
    {
        $this->consenti($attivita->gestisce($request->user()) || $attivita->haDocente($request->user()));
        $incontri = $attivita->incontri()->whereNotNull('registrato_il')->with('presenze')->get();
        $frequenze = $attivita->frequenze();

        return $esporta->risposta($formato, 'Presenze - '.$attivita->titolo, ['Studente', 'Classe', 'Gruppo', ...$incontri->map(fn ($i) => $i->data->format('d/m')), 'Ore', '%'],
            $attivita->alunni()->with('iscrizioneCorrente.classe')->get()->map(fn ($a) => [$a->nominativo, $a->classe?->nome, $attivita->gruppi->firstWhere('id', $a->pivot->gruppo_id)?->nome,
                ...$incontri->map(fn ($i) => $i->riguarda($a) ? (($i->presenze->firstWhere('alunno_id', $a->id)?->minuti ?? 0) > 0 ? 'P' : 'A') : '-'), self::ore($frequenze[$a->id]['frequentati']), $frequenze[$a->id]['percentuale']]));
    }

    public static function ore(int $minuti): string
    {
        return rtrim(rtrim(number_format($minuti / 60, 1, ',', ''), '0'), ',');
    }

    // --- Ore di scuola-lavoro

    /** Il referente dell'attività riconosce il totale fisso agli studenti scelti, oppure annulla la conferma. */
    public function confermaFsl(Request $request, Attivita $attivita, ScuolaLavoro $fsl)
    {
        $u = $request->user();
        $this->consenti($attivita->confermaFsl($u));
        abort_unless($attivita->fsl_modo === 'forfait' && $attivita->fsl_ore, 422);
        if ($request->boolean('annulla')) {
            $fsl->annullaConferma($attivita);

            return $this->fatto('Conferma annullata: le ore di scuola-lavoro di questa attività sono state tolte.');
        }
        $dati = $request->validate(['alunni' => 'required|array', 'alunni.*' => 'integer'], ['alunni.required' => 'Scegli almeno uno studente.']);
        $n = $fsl->conferma($attivita, $dati['alunni'], $u);
        $esclusi = count(array_unique($dati['alunni'])) - $n;

        return $this->fatto(($n === 1 ? 'Ore riconosciute a uno studente.' : "Ore riconosciute a $n studenti.").($esclusi > 0 ? " $esclusi non le ricevono: non sono nel triennio o si sono ritirati." : ''));
    }

    // --- Attestati

    public function concludi(Request $request, Attivita $attivita)
    {
        $this->consenti($attivita->gestisce($request->user()));
        $attivita->update(['conclusa_il' => $attivita->conclusa_il ? null : now()]);

        return $this->fatto($attivita->conclusa_il ? 'Attività conclusa.' : 'Attività riaperta.');
    }

    /** Il referente parte dal modello generale e ne crea uno proprio dell'attività. */
    public function modello(Request $request, Attivita $attivita)
    {
        $this->consenti($attivita->emette($request->user()));
        $dati = $request->validate(['modello_id' => ['nullable', Rule::exists('modelli', 'id')->where('tipo', 'attestato')->whereNull('attivita_id')], 'personalizza' => 'nullable|boolean']);
        if ($request->boolean('personalizza')) {
            $base = $attivita->modelloAttestato();
            $proprio = Modello::firstOrCreate(['attivita_id' => $attivita->id, 'tipo' => 'attestato'], ['nome' => mb_substr('Attestato '.$attivita->titolo, 0, 100), 'testo' => $base->testo, 'originale' => $base->testo]);
            $attivita->update(['modello_id' => $proprio->id]);

            return redirect()->route('modelli.edit', $proprio);
        }
        $attivita->update(['modello_id' => $dati['modello_id'] ?? null]);

        return $this->fatto('Modello scelto.');
    }

    private function testo(Attivita $a, Alunno $alunno, array $f): string
    {
        return Segnaposto::applica($a->modelloAttestato()->testo, [
            'alunno' => $alunno->nominativo, 'nascita' => $alunno->data_nascita ? 'nato/a '.($alunno->luogo_nascita ? "a {$alunno->luogo_nascita} " : '').'il '.$alunno->data_nascita->format('d/m/Y') : '',
            'classe' => $alunno->classe?->nome_completo, 'attivita' => $a->titolo, 'dal' => $a->dal->format('d/m/Y'), 'al' => $a->al->format('d/m/Y'), 'ore' => self::ore($f['frequentati']), 'ore_totali' => self::ore($f['totale']),
            'percentuale' => str_replace('.', ',', (string) $f['percentuale']).'%', 'gruppo' => $a->gruppi->firstWhere('id', $alunno->pivot?->gruppo_id)?->nome, 'referente' => $a->referente->nominativo, 'anno_scolastico' => $a->annoScolastico->nome,
        ]);
    }

    public function emetti(Request $request, Attivita $attivita)
    {
        $u = $request->user();
        $this->consenti($attivita->emette($u));
        $dati = $request->validate(['alunni' => 'required|array', 'alunni.*' => 'integer'], ['alunni.required' => 'Scegli almeno uno studente.']);
        if (! $attivita->conclusa_il) {
            return back()->withErrors('Gli attestati si emettono dopo aver concluso l\'attività.');
        }
        $frequenze = $attivita->frequenze();
        $gia = $attivita->attestati()->pluck('alunno_id');
        $n = 0;
        $esclusi = [];
        DB::transaction(function () use ($attivita, $dati, $frequenze, $gia, $u, &$n, &$esclusi) {
            foreach ($attivita->alunni()->with('iscrizioneCorrente.classe')->whereIn('alunni.id', $dati['alunni'])->whereNotIn('alunni.id', $gia)->get() as $a) {
                $f = $frequenze[$a->id];
                // Sotto la soglia di frequenza decide il dirigente.
                if (! $f['frequentati'] || ($f['percentuale'] < $attivita->soglia && ! $u->dirigente())) {
                    $esclusi[] = $a->nominativo;

                    continue;
                }
                Attestato::create(['anno_scolastico_id' => $attivita->anno_scolastico_id, 'numero' => 1 + (int) Attestato::where('anno_scolastico_id', $attivita->anno_scolastico_id)->lockForUpdate()->max('numero'),
                    'attivita_id' => $attivita->id, 'alunno_id' => $a->id, 'testo' => $this->testo($attivita, $a, $f), 'ore' => $f['frequentati'] / 60, 'emesso_da' => $u->id, 'emesso_il' => now()]);
                $n++;
            }
        });
        set_time_limit(600);
        foreach ($attivita->attestati()->whereNull('annullato_il')->whereNotIn('alunno_id', $gia)->get() as $x) {
            app(Protocollo::class)->evento('attestato', $x);
        }
        $r = $this->fatto("$n attestati emessi.");

        return $esclusi ? $r->withErrors('Frequenza insufficiente, attestato non emesso: '.implode(', ', $esclusi).'.') : $r;
    }

    public function annulla(Request $request, Attestato $attestato)
    {
        $this->consenti($attestato->attivita->emette($request->user()));
        $attestato->update(['annullato_il' => now()]);

        return $this->fatto('Attestato annullato: il suo numero non verrà riutilizzato.');
    }

    /** Anteprima del modello con dati di esempio o attestato emesso. */
    public function anteprima(Request $request, Attivita $attivita)
    {
        $this->consenti($attivita->emette($request->user()));
        $alunno = $attivita->alunni()->with('iscrizioneCorrente.classe')->first() ?? new Alunno(['cognome' => 'Cognome', 'nome' => 'Nome']);
        $f = $attivita->frequenze()[$alunno->id] ?? ['frequentati' => 0, 'totale' => 0, 'percentuale' => 0];
        $x = new Attestato(['testo' => $this->testo($attivita, $alunno, $f)]);

        return $this->pdf($x->setRelation('attivita', $attivita), 'anteprima-attestato.pdf');
    }

    public function attestato(Request $request, Attestato $attestato)
    {
        $this->consenti($attestato->visibileA($request->user()));

        $nome = 'attestato-'.Str::slug($attestato->alunno->nominativo).'.pdf';

        return $attestato->annullato_il ? $this->pdf($attestato, $nome) : app(CopieProtocollate::class)->scarica('attestato', $attestato, $nome, fn () => $this->pdf($attestato, $nome));
    }

    private function pdf(Attestato $a, string $nome)
    {
        return Pdf::loadView('pdf.attestato', ['attestato' => $a])->setPaper('a4', 'landscape')->download($nome);
    }
}
