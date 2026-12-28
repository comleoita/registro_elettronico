<?php

namespace App\Http\Controllers;

use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Corsi\Corso;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\GruppoClasse;
use App\Models\Indirizzo;
use App\Models\Lezione;
use App\Models\Materiale;
use App\Models\Nota;
use App\Models\Plesso;
use App\Services\Articolazione;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Classi articolate: indirizzi dei gruppi, materie insieme o separate, studenti e cattedre, tutto in una pagina. */
class GruppoClasseController extends Controller
{
    public function index(Classe $classe, Articolazione $articolazione)
    {
        $inizio = $classe->annoScolastico->inizio->year;
        $classe->load(['gruppi.indirizzoStudio.materie', 'materieArticolate', 'cattedre.materia', 'cattedre.docente']);
        $dati = [
            'classe' => $classe,
            'alunni' => $classe->alunniIl(),
            'usati' => $classe->cattedre->whereNotNull('gruppo_id')->countBy('gruppo_id'),
            'indirizzi' => Indirizzo::where('ordine', $classe->ordine)->orderBy('id')->get()->filter(fn ($i) => $i->valePer($classe->anno, $inizio))->pluck('nome', 'id'),
            'quadro' => $classe->quadroArticolato(),
            'aule' => $this->aule($classe),
        ];
        if ($classe->gruppi->count() > 1) {
            $ore = Cattedra::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->toBase()->selectRaw('docente_id, sum(ore_settimanali) as ore')->groupBy('docente_id')->pluck('ore', 'docente_id');
            $dati += [
                'posti' => $articolazione->posti($classe), 'fuori' => $articolazione->fuori($classe),
                'docenti' => Docente::with('classeConcorso')->where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()
                    ->map(fn ($d) => (object) ['id' => $d->id, 'codice' => $d->classeConcorso?->codice, 'nome' => $d->nominativo.' ('.($d->classeConcorso ? $d->classeConcorso->codice.', ' : '').(int) ($ore[$d->id] ?? 0).' ore)']),
            ];
        }

        return view('classi.gruppi', $dati);
    }

    /** Aule del plesso della classe, esclusa la sua. @return array<int, string> */
    private function aule(Classe $classe): array
    {
        return Aula::where('attiva', true)->where('tipo', 'aula')->when($classe->aula_id, fn ($q, $a) => $q->whereKeyNot($a))->orderBy('nome')->get()->filter(fn ($a) => Plesso::vicini($a->sede, $classe->sede))
            ->mapWithKeys(fn ($a) => [$a->id => $a->nome.($a->posti ? " ({$a->posti} posti)" : '')])->all();
    }

    private function indirizzoValido(Classe $classe): \Closure
    {
        return function ($a, $v, $no) use ($classe) {
            $i = Indirizzo::find($v);
            if (! $i || $i->ordine !== $classe->ordine || ! $i->valePer($classe->anno, $classe->annoScolastico->inizio->year)) {
                $no('L\'indirizzo scelto non è previsto per questo anno di corso.');
            }
        };
    }

    /** Crea in una volta i gruppi degli indirizzi scelti: le materie comuni e separate si ricavano dai quadri orari. */
    public function articola(Request $request, Classe $classe, Articolazione $articolazione)
    {
        $request->merge(['indirizzi' => array_values(array_filter((array) $request->input('indirizzi')))]);
        $dati = $request->validate(['indirizzi' => 'array|min:2|max:4', 'indirizzi.*' => ['distinct', $this->indirizzoValido($classe)]],
            ['indirizzi.min' => 'Scegli almeno due indirizzi.', 'indirizzi.*.distinct' => 'Scegli indirizzi diversi.']);
        $articolazione->crea($classe, $dati['indirizzi']);

        return $this->fatto('Gruppi creati. Controlla le materie, poi assegna studenti e cattedre.');
    }

    private function valida(Request $request, Classe $classe, ?GruppoClasse $gruppo = null): array
    {
        $dati = $request->validate([
            'nome' => ['required', 'string', 'max:40', Rule::unique('gruppi_classe')->where('classe_id', $classe->id)->ignore($gruppo)],
            'indirizzo_id' => ['required', $this->indirizzoValido($classe)],
            'indirizzo' => 'nullable|string|max:120',
            'ore_settimanali' => 'nullable|integer|between:20,45',
            'aula_id' => ['nullable', Rule::in(array_keys($this->aule($classe)))],
        ], ['nome.unique' => 'Nella classe c\'è già un gruppo con questo nome.', 'indirizzo_id.required' => 'Scegli l\'indirizzo di studio del gruppo.']);
        // Senza indicazione le ore sono quelle del quadro orario dell'indirizzo.
        $dati['ore_settimanali'] ??= Indirizzo::find($dati['indirizzo_id'])->oreAnno($classe->anno);
        $dati += ['indirizzo' => null, 'aula_id' => null];

        return $dati;
    }

    public function store(Request $request, Classe $classe)
    {
        $classe->gruppi()->create($this->valida($request, $classe));

        return $this->fatto('Gruppo creato. Ora assegna gli studenti e le cattedre.');
    }

    public function update(Request $request, GruppoClasse $gruppo)
    {
        $gruppo->update($this->valida($request, $gruppo->classe, $gruppo));

        return $this->fatto('Gruppo aggiornato.');
    }

    public function destroy(GruppoClasse $gruppo)
    {
        // Senza il gruppo questi dati risulterebbero di tutta la classe.
        foreach ([$gruppo->cattedre(), Lezione::where('gruppo_id', $gruppo->id), EventoAgenda::where('gruppo_id', $gruppo->id), Materiale::where('gruppo_id', $gruppo->id), Nota::where('gruppo_id', $gruppo->id), Corso::where('gruppo_id', $gruppo->id)->conContenuti()] as $q) {
            if ($q->exists()) {
                return back()->withErrors('Il gruppo ha cattedre, lezioni, note, impegni, materiali o contenuti nella classe virtuale: non si può eliminare.');
            }
        }
        $gruppo->iscrizioni()->update(['gruppo_id' => null]);
        $gruppo->delete();

        return $this->fatto('Gruppo eliminato.');
    }

    /** Sposta una materia fra "insieme" e "separata". Se si torna alla proposta dei quadri orari non resta nessuna scelta salvata. */
    public function materia(Request $request, Classe $classe)
    {
        $dati = $request->validate(['materia' => 'required|string|max:150', 'insieme' => 'required|boolean']);
        $m = $classe->quadroArticolato()[$dati['materia']] ?? null;
        abort_unless((bool) $m?->inTutti, 422, 'La materia non è prevista in tutti i gruppi.');
        $insieme = $request->boolean('insieme');
        $scelta = $classe->materieArticolate()->firstOrNew(['materia' => $m->materia]);
        if ($insieme !== $m->proposta) {
            $scelta->fill(['insieme' => $insieme])->save();
        } elseif ($scelta->exists) {
            $scelta->delete();
        }

        return $this->fatto($m->materia.($insieme ? ': tutta la classe insieme.' : ': gruppi separati.'));
    }

    public function studenti(Request $request, Classe $classe)
    {
        $regola = Rule::exists('gruppi_classe', 'id')->where('classe_id', $classe->id);
        $dati = $request->validate(['gruppi' => 'nullable|array', 'gruppi.*' => ['nullable', $regola], 'mancanti' => ['nullable', $regola]]);
        $scelti = $dati['gruppi'] ?? [];
        DB::transaction(function () use ($classe, $scelti, $dati) {
            foreach ($classe->iscrizioni()->with('alunno')->get() as $i) {
                $gruppo = array_key_exists($i->alunno_id, $scelti) ? $scelti[$i->alunno_id] : $i->gruppo_id;
                // Chi è già uscito dalla classe resta com'era.
                $gruppo = $i->al === null ? $gruppo ?? $dati['mancanti'] ?? null : $gruppo;
                $i->update(['gruppo_id' => $gruppo]);
            }
        });

        return $this->fatto('Gruppi degli studenti salvati.');
    }

    public function cattedre(Request $request, Classe $classe, Articolazione $articolazione)
    {
        $dati = $request->validate(['posti' => 'required|array', 'posti.*' => 'nullable|exists:docenti,id']);
        $n = $articolazione->assegna($classe, $dati['posti']);

        return $n ? $this->fatto($n === 1 ? 'Cattedra assegnata.' : "$n cattedre assegnate.") : back()->withErrors('Scegli almeno un docente.');
    }

    /** Passa una cattedra già assegnata da tutta la classe a un gruppo, o viceversa. */
    public function sposta(Request $request, Cattedra $cattedra, Articolazione $articolazione)
    {
        $dati = $request->validate(['gruppo_id' => ['nullable', Rule::exists('gruppi_classe', 'id')->where('classe_id', $cattedra->classe_id)]]);
        $errore = $articolazione->sposta($cattedra, isset($dati['gruppo_id']) ? GruppoClasse::find($dati['gruppo_id']) : null);

        return $errore ? back()->withErrors($errore) : $this->fatto('Cattedra aggiornata.');
    }
}
