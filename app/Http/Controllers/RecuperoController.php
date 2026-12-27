<?php

namespace App\Http\Controllers;

use App\Models\Aula;
use App\Models\Docente;
use App\Models\Recuperi\Incaricato;
use App\Models\Recuperi\Prova;
use App\Models\Recuperi\Sessione;
use App\Services\Calendario\Recuperi;
use App\Services\Notifiche;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Prove per il giudizio sospeso: calcolo, calendario, nomine e risultati. */
class RecuperoController extends Controller
{
    public function __construct(private Recuperi $recuperi) {}

    private function sessione(): Sessione
    {
        return Sessione::perAnno(anno_corrente() ?? abort(422, 'Definire l\'anno scolastico corrente.'));
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $s = $this->sessione();
        $prove = $s->exists ? $s->prove()->with(['materia', 'aula', 'sessione', 'studenti.classe', 'docenti.docente', 'docenti.alPostoDi'])->get()->filter(fn ($p) => $p->vede($u)) : collect();
        $voti = $u->gestione() ? $this->recuperi->insufficienze() : collect();

        return view('recuperi.index', [
            's' => $s, 'prove' => $prove->groupBy(fn ($p) => $p->data->format('Y-m-d')), 'stato' => $this->recuperi->stato(), 'voti' => $voti,
            'studenti' => $voti->pluck('alunno_id')->unique()->count(), 'materie' => $voti->groupBy('materia.nome')->sortKeys(), 'daConfermare' => $s->exists ? $s->daConfermare() : 0, 'esiti' => $s->exists && $s->conEsiti(),
        ]);
    }

    public function calcola(Request $request)
    {
        $this->consenti($request->user()->dirigenza());
        $s = $this->sessione();
        $dati = $request->validate([
            'dal' => 'required|date', 'al' => 'required|date|after_or_equal:dal', 'ora_inizio' => 'required|date_format:H:i', 'ora_fine' => 'required|date_format:H:i|after:ora_inizio',
            'minuti_scritta' => 'required|integer|between:15,360', 'minuti_pratica' => 'required|integer|between:15,360', 'minuti_orale' => 'required|integer|between:5,120',
            'docenti_minimi' => 'required|integer|between:2,5', 'riempimento' => 'required|integer|between:20,100',
        ], ['docenti_minimi.between' => 'Servono almeno due docenti per prova.']);
        if (now()->parse($dati['dal'])->diffInDays($dati['al']) > 40) {
            return back()->withInput()->withErrors('Il periodo delle prove può durare al massimo 40 giorni.');
        }
        if ($s->exists && $s->conEsiti()) {
            return back()->withErrors('Ci sono già presenze o voti registrati: il calendario non si può ricalcolare. Sposta le singole prove.');
        }
        $s->fill($dati)->save();
        $r = $this->recuperi->calcola($s);

        return $this->fatto("Calendario calcolato: {$r['prove']} prove. Controllalo prima di pubblicarlo.");
    }

    public function pubblica(Request $request, Notifiche $notifiche)
    {
        $this->consenti($request->user()->dirigenza());
        $s = $this->sessione();
        abort_unless($s->exists && $s->prove()->exists(), 422, 'Prima calcola il calendario.');
        if ($s->pubblicata_il) {
            $s->update(['pubblicata_il' => null]);

            return $this->fatto('Calendario non più visibile a docenti e famiglie.');
        }
        if ($n = $s->daConfermare()) {
            return back()->withErrors("Conferma prima le nomine dei sostituti: ne mancano $n.");
        }
        $s->update(['pubblicata_il' => now()]);
        $prove = $s->prove()->with(['studenti.alunno.user', 'studenti.alunno.genitori', 'docenti.docente'])->get();
        $periodo = 'Dal '.$s->dal->format('d/m/Y').' al '.$s->al->format('d/m/Y');
        $notifiche->invia($prove->flatMap(fn ($p) => $p->docenti->pluck('docente.user_id'))->filter()->unique()->values(), 'riunione', 'Prove di recupero: i tuoi turni', "$periodo. Apri il calendario per vedere giorni, orari e aule.", route('recuperi.index'));
        foreach ($prove->flatMap->studenti->pluck('alunno')->unique('id') as $a) {
            $notifiche->invia($a->genitori->pluck('user_id')->push($a->user_id)->filter()->unique()->values(), 'comunicazione', "Prove di recupero di {$a->nome}", "$periodo. Trovi giorni, orari e aule nella pagina dello studente.", route('famiglia.show', [$a, 'documenti']));
        }

        return $this->fatto('Calendario pubblicato: docenti e famiglie interessate hanno ricevuto un avviso.');
    }

    public function show(Request $request, Prova $prova)
    {
        $prova->load(['materia', 'aula', 'sessione', 'studenti.alunno', 'studenti.classe', 'studenti.votoDiScrutinio', 'docenti.docente', 'docenti.alPostoDi']);
        $this->consenti($prova->vede($request->user()));
        $dirige = $request->user()->dirigenza();

        return view('recuperi.prova', [
            'p' => $prova, 'valuta' => $prova->valuta($request->user()) && $prova->sessione->pubblicata_il, 'dirige' => $dirige, 'avvisi' => $dirige ? $this->recuperi->controlla($prova) : [],
            'aule' => $dirige ? Aula::where('attiva', true)->orderBy('nome')->get()->mapWithKeys(fn ($a) => [$a->id => $a->nome.($a->posti ? " ({$a->posti} posti)" : '')]) : collect(),
            'docenti' => $dirige ? Docente::where('attivo', true)->with('classeConcorso')->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo.($d->classeConcorso ? " ({$d->classeConcorso->codice})" : '')]) : collect(),
        ]);
    }

    public function sposta(Request $request, Prova $prova)
    {
        $this->consenti($request->user()->dirigenza());
        $prova->update($request->validate(['data' => 'required|date', 'inizio' => 'required|date_format:H:i', 'fine' => 'required|date_format:H:i|after:inizio', 'aula_id' => 'nullable|exists:aule,id']));

        return $this->avvisi($prova, 'Prova aggiornata.');
    }

    /** Conferma o cambio del sostituto, aggiunta e rimozione di docenti. */
    public function nomina(Request $request, Prova $prova)
    {
        $this->consenti($request->user()->dirigenza());
        $dati = $request->validate(['incaricato' => ['nullable', Rule::exists('recuperi_docenti', 'id')->where('prova_id', $prova->id)], 'docente_id' => ['required_without:incaricato', 'nullable', Rule::exists('docenti', 'id')->where('attivo', true)], 'ruolo' => ['nullable', Rule::in(array_keys(Incaricato::RUOLI))], 'togli' => 'nullable|boolean']);
        $i = isset($dati['incaricato']) ? Incaricato::find($dati['incaricato']) : null;
        $scelto = isset($dati['docente_id']) ? (int) $dati['docente_id'] : $i?->docente_id;
        if ($request->boolean('togli') && $i) {
            $i->delete();

            return $this->avvisi($prova, 'Docente tolto dalla prova.');
        }
        if ($prova->docenti()->reorder()->where('docente_id', $scelto)->when($i, fn ($q) => $q->whereKeyNot($i->id))->exists()) {
            return back()->withErrors('Questo docente è già fra quelli della prova.');
        }
        if ($i) {
            $i->update(['docente_id' => $scelto, 'confermato' => true]);
        } else {
            $prova->docenti()->create(['docente_id' => $scelto, 'ruolo' => $dati['ruolo'] ?? 'assistente']);
        }

        return $this->avvisi($prova, $i ? 'Nomina confermata.' : 'Docente aggiunto.');
    }

    private function avvisi(Prova $p, string $messaggio)
    {
        $errori = $this->recuperi->controlla($p->fresh());

        return $errori ? $this->fatto($messaggio)->withErrors($errori) : $this->fatto($messaggio);
    }

    public function esiti(Request $request, Prova $prova)
    {
        $prova->load(['sessione', 'docenti', 'studenti.votoDiScrutinio.scrutinio']);
        $this->consenti($prova->valuta($request->user()));
        abort_unless($prova->sessione->pubblicata_il, 422, 'Il calendario non è ancora pubblicato.');
        $dati = $request->validate(['righe' => 'required|array', 'righe.*.presente' => 'nullable|boolean', 'righe.*.voto' => 'nullable|integer|between:1,10', 'righe.*.giudizio' => 'nullable|string|max:500'])['righe'];
        $chiusi = 0;
        DB::transaction(function () use ($prova, $dati, &$chiusi) {
            foreach ($prova->studenti as $x) {
                if (! $r = $dati[$x->id] ?? null) {
                    continue;
                }
                if ($x->votoDiScrutinio->scrutinio->integrativo_chiuso_il) {
                    $chiusi++;

                    continue;
                }
                $presente = isset($r['presente']) ? (bool) $r['presente'] : null;
                $x->update(['presente' => isset($r['voto']) ? true : $presente, 'voto' => $r['voto'] ?? null, 'giudizio' => $r['giudizio'] ?? null]);
            }
        });

        return $this->fatto('Risultati salvati: il Consiglio li trova nello scrutinio differito.'.($chiusi ? " $chiusi non modificati perché lo scrutinio differito è chiuso." : ''));
    }

    /** "calendario" è senza nomi, da esporre; "elenchi" ha studenti e firme, per i docenti delle prove. */
    public function stampa(Request $request, string $documento)
    {
        $this->consenti($request->user()->gestione());
        $s = $this->sessione();
        abort_unless($s->exists, 404);
        $prove = $s->prove()->with(['materia', 'aula', 'studenti.alunno', 'studenti.classe', 'docenti.docente'])->get();

        return Pdf::loadView('pdf.prove-recupero', ['s' => $s, 'prove' => $prove, 'elenchi' => $documento === 'elenchi'])->setPaper('a4', $documento === 'elenchi' ? 'portrait' : 'landscape')->download("prove-di-recupero-$documento.pdf");
    }
}
