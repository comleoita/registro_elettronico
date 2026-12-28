<?php

namespace App\Http\Controllers;

use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\ClasseConcorso;
use App\Models\Docente;
use App\Models\GruppoClasse;
use App\Models\Materia;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\Plesso;
use App\Models\Sostituzione;
use App\Services\Articolazione;
use App\Services\EsportaTabella;
use App\Services\OccupazioneAule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CattedraController extends Controller
{
    private function elenco(Request $request)
    {
        return Cattedra::with(['docente', 'classe', 'materia', 'classeConcorso', 'sostituzioni.supplente', 'alunniSeguiti'])
            ->whereIn('classe_id', Classe::correnti()->reorder()->select('id'))
            ->when(GruppoClasse::daScelta($request->query('classe')), fn ($q, $s) => $q->where('classe_id', $s[0]->id)->when($s[1], fn ($w, $g) => $w->where(fn ($x) => $x->whereNull('gruppo_id')->orWhere('gruppo_id', $g->id))))
            ->when($request->integer('docente'), fn ($q, $id) => $q->where('docente_id', $id))
            ->get()->sortBy(fn ($c) => $c->docente->nominativo.$c->classe->nome.$c->materia_gruppo)->values();
    }

    public function index(Request $request)
    {
        $cattedre = $this->elenco($request);

        return view('cattedre.index', [
            'cattedre' => $cattedre,
            'ore' => $cattedre->groupBy('docente_id')->map->sum('ore_settimanali'),
            'classi' => $classi = Classe::correnti()->with(['indirizzoStudio.materie', 'gruppi.indirizzoStudio.materie', 'materieArticolate'])->get(),
            'quadri' => $classi->filter(fn ($c) => $c->indirizzoStudio || $c->articolata())->mapWithKeys(fn ($c) => ["{$c->id}" => $c->quadroComune()] + $c->gruppi->mapWithKeys(fn ($g) => ["g{$g->id}" => $g->setRelation('classe', $c)->quadroSeparato()])->all())
                ->map(fn ($quadro, $k) => $quadro->mapWithKeys(fn ($q) => [$q->materia => [$q->oreProposte(($classi->firstWhere('id', (int) $k) ?? $classi->first(fn ($c) => $c->gruppi->contains('id', (int) substr($k, 1))))->anno), $q->codici()]])),
            'docenti' => Docente::with('classeConcorso')->where('attivo', true)->orderBy('cognome')->orderBy('nome')->get(),
            'materie' => Materia::with('classiConcorso')->orderBy('ordine')->orderBy('nome')->get(),
            'concorso' => ClasseConcorso::where('attiva', true)->orderBy('codice')->get(),
        ]);
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Quadro delle cattedre', ['Docente', 'Classe', 'Materia', 'Classe di concorso', 'Tipo', 'Ore'],
            $this->elenco($request)->map(fn ($c) => [$c->docente->nominativo, $c->classe->nome, $c->materia_gruppo, $c->classeConcorso?->codice, etichetta('tipi_cattedra', $c->tipo), $c->ore_settimanali]));
    }

    public function store(Request $request)
    {
        $dati = $request->validate([
            'docente_id' => 'required|exists:docenti,id',
            'classi' => 'required|array|min:1',
            'classi.*' => fn ($a, $v, $no) => (GruppoClasse::daScelta($v)[0] ?? null)?->anno_scolastico_id === anno_corrente()?->id || $no('La classe scelta non esiste.'),
            'materia_id' => 'required|exists:materie,id',
            'classe_concorso_id' => 'nullable|exists:classi_concorso,id',
            'tipo' => ['required', Rule::in(array_keys(config('registro.tipi_cattedra')))],
            'ore_settimanali' => 'required|integer|min:1|max:24',
            'dal' => 'nullable|date',
            'al' => 'nullable|date|after_or_equal:dal',
        ]);
        $materia = Materia::with('classiConcorso')->find($dati['materia_id']);
        $dati['classe_concorso_id'] ??= Docente::find($dati['docente_id'])->classe_concorso_id;
        $classi = array_map(GruppoClasse::daScelta(...), $dati['classi']);
        unset($dati['classi']);
        $avviso = $this->controllaQuadro($materia, $dati, $classi);
        $n = 0;
        foreach ($classi as [$classe, $gruppo]) {
            // Il sostegno riguarda sempre tutta la classe: gli alunni seguiti si indicano a parte.
            $gruppoId = $materia->tipo === 'sostegno' || $dati['tipo'] === 'sostegno' ? null : $gruppo?->id;
            $n += (int) Cattedra::firstOrCreate(['docente_id' => $dati['docente_id'], 'classe_id' => $classe->id, 'materia_id' => $dati['materia_id'], 'gruppo_id' => $gruppoId], $dati)->wasRecentlyCreated;
        }

        return $this->fatto("$n cattedre assegnate.$avviso");
    }

    /** La materia deve essere nel quadro orario di ogni classe; una classe di concorso atipica viene solo segnalata. */
    private function controllaQuadro(Materia $materia, array $dati, array $classi): string
    {
        $codice = ClasseConcorso::find($dati['classe_concorso_id'])?->codice;
        $libera = in_array($materia->tipo, ['civica', 'sostegno', 'alternativa', 'studio'], true) || in_array($dati['tipo'], ['sostegno', 'potenziamento'], true);
        $ammesse = $materia->classiConcorso->pluck('codice');
        $assenti = [];
        foreach ($classi as [$classe, $gruppo]) {
            $indirizzi = $gruppo ? collect([$gruppo->indirizzoStudio]) : ($classe->articolata() ? $classe->gruppi->map->indirizzoStudio : collect([$classe->indirizzoStudio]));
            if ($libera || $indirizzi->filter()->isEmpty()) {
                continue;
            }
            $riga = ($gruppo ? $gruppo->quadroOrario() : $classe->quadroComune())->firstWhere('materia', $materia->nome);
            if (! $riga) {
                if (! $gruppo && $classe->quadroOrario()->contains('materia', $materia->nome)) {
                    throw ValidationException::withMessages(['materia_id' => "{$materia->nome} in {$classe->nome} si svolge separata: assegnala al gruppo, oppure uniscila nella pagina Gruppi e materie."]);
                }
                $assenti[] = $gruppo?->nome_completo ?? $classe->nome;
            } elseif ($gruppo && $dati['tipo'] !== 'compresenza' && ! $gruppo->setRelation('classe', $classe)->quadroSeparato()->contains('materia', $materia->nome)) {
                throw ValidationException::withMessages(['materia_id' => "{$materia->nome} in {$classe->nome} si svolge insieme: assegnala a tutta la classe, oppure separala nella pagina Gruppi e materie."]);
            } else {
                $ammesse = $dati['tipo'] === 'compresenza' ? $indirizzi->filter()->flatMap->codiciCompresenza()->unique()->values() : collect($riga->codici());
            }
        }
        if ($assenti) {
            throw ValidationException::withMessages(['materia_id' => "{$materia->nome} non è prevista dal quadro orario in ".implode(', ', $assenti).'. Se la scuola ha un piano diverso, aggiornalo in Impostazioni, Indirizzi di studio.']);
        }

        return ! $libera && $ammesse->isNotEmpty() && ! $ammesse->contains($codice)
            ? ' Attenzione: la classe di concorso '.($codice ?? 'mancante').' non è tra quelle ammesse ('.$ammesse->join(', ').').' : '';
    }

    public function destroy(Cattedra $cattedra)
    {
        if ($cattedra->civica() && ! $cattedra->ore_settimanali) {
            return back()->withErrors('L\'educazione civica è di tutti i docenti della classe e segue il coordinatore: non si rimuove da qui.');
        }
        $cattedra->delete();

        return $this->fatto('Cattedra rimossa: i voti e le lezioni già registrati restano.');
    }

    /** Supplenza su cattedra: il supplente ottiene i diritti del titolare solo nelle date indicate. */
    public function sostituisci(Request $request)
    {
        $dati = $request->validate([
            'titolare_id' => 'required|exists:docenti,id',
            'supplente_id' => 'required|exists:docenti,id|different:titolare_id',
            'cattedre' => 'nullable|array',
            'cattedre.*' => 'integer',
            'dal' => 'required|date',
            'al' => 'required|date|after_or_equal:dal',
        ]);
        $cattedre = Cattedra::where('docente_id', $dati['titolare_id'])->whereIn('classe_id', Classe::correnti()->reorder()->select('id'))
            ->when($dati['cattedre'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))->pluck('id');
        if ($cattedre->isEmpty()) {
            return back()->withErrors('Il titolare non ha cattedre da coprire.');
        }
        foreach ($cattedre as $id) {
            Sostituzione::updateOrCreate(['cattedra_id' => $id, 'supplente_id' => $dati['supplente_id'], 'dal' => $dati['dal']], ['al' => $dati['al']]);
        }

        return $this->fatto("Supplenza registrata su {$cattedre->count()} cattedre.");
    }

    public function eliminaSostituzione(Sostituzione $sostituzione)
    {
        $sostituzione->delete();

        return $this->fatto('Supplenza eliminata.');
    }

    public function orario(Request $request, ?Classe $classe = null)
    {
        $classi = Classe::correnti()->get();
        $classe = $classe?->exists ? $classe : $classi->first();

        return view('cattedre.orario', [
            'classi' => $classi,
            'classe' => $classe,
            'cattedre' => $classe?->cattedre()->with(['docente', 'materia'])->get() ?? collect(),
            'griglia' => $classe ? OrarioLezione::with(['cattedra.docente', 'cattedra.materia', 'aulaAssegnata'])->whereHas('cattedra', fn ($q) => $q->where('classe_id', $classe->id))->get()->groupBy(fn ($o) => $o->giorno.'-'.$o->ora) : collect(),
            'ore' => OraLezione::orderBy('numero')->get(),
            'aule' => Aula::where('attiva', true)->orderBy('nome')->pluck('nome', 'id'),
        ]);
    }

    public function aggiungiOrario(Request $request, Classe $classe, Articolazione $articolazione)
    {
        $dati = $request->validate([
            'cattedra_id' => ['required', Rule::exists('cattedre', 'id')->where('classe_id', $classe->id)],
            'giorno' => 'required|integer|between:1,6',
            'ora' => 'required|exists:ore_lezione,numero',
            'aula_id' => 'nullable|exists:aule,id',
        ]);
        $cattedra = Cattedra::with('materia')->find($dati['cattedra_id']);
        $docente = $cattedra->docente_id;
        $occupato = OrarioLezione::where('giorno', $dati['giorno'])
            ->whereHas('cattedra', fn ($q) => $q->where('docente_id', $docente)->where(fn ($w) => $w->where('classe_id', '!=', $classe->id)->when($classe->articolata(), fn ($x) => $x->orWhere('gruppo_id', '!=', $cattedra->gruppo_id ?? 0)))->whereIn('classe_id', Classe::correnti()->reorder()->select('id')))
            ->where('cattedra_id', '!=', $cattedra->id)->with('cattedra.classe')->get()->first(fn ($o) => Plesso::accavalla($classe->sede, (int) $dati['ora'], $o->cattedra->classe->sede, $o->ora));
        if ($occupato) {
            return back()->withErrors("Il docente a quell'ora è già in {$occupato->cattedra->classe_gruppo}.");
        }
        if ($urto = $articolazione->sovrapposta($cattedra, (int) $dati['giorno'], (int) $dati['ora'])) {
            return back()->withErrors("A quell'ora gli stessi studenti hanno già {$urto->materia_gruppo}.");
        }
        $aula = isset($dati['aula_id']) ? Aula::find($dati['aula_id']) : null;
        if ($aula) {
            $dentro = OrarioLezione::correnti()->where(['giorno' => $dati['giorno'], 'ora' => $dati['ora'], 'aula_id' => $aula->id])->with('cattedra.materia')->get()->pluck('cattedra')
                ->filter(fn ($c) => $c->classe_id !== $classe->id || $c->separataDa($cattedra))->unique(fn ($c) => $c->classe_id.'-'.$c->gruppo_id)->count();
            if ($dentro >= $aula->classi_insieme) {
                return back()->withErrors("{$aula->nome} a quell'ora è occupata.");
            }
        }
        OrarioLezione::updateOrCreate(['cattedra_id' => $dati['cattedra_id'], 'giorno' => $dati['giorno'], 'ora' => $dati['ora']], ['aula_id' => $aula?->id, 'aula' => $aula ? mb_substr($aula->nome, 0, 40) : null]);

        $alunni = $cattedra->sostegno() || $cattedra->tipo === 'compresenza' ? 0 : $cattedra->alunniIl()->count();

        $divisa = ! $aula && $cattedra->gruppo_id && OrarioLezione::where(['giorno' => $dati['giorno'], 'ora' => $dati['ora'], 'aula_id' => null])->whereHas('cattedra', fn ($q) => $q->where('classe_id', $classe->id)->whereNotNull('gruppo_id')->where('gruppo_id', '!=', $cattedra->gruppo_id)->where('tipo', 'titolare'))->exists();
        $libere = $divisa ? app(OccupazioneAule::class)->libere($classe, (int) $dati['giorno'], (int) $dati['ora'], $alunni) : collect();

        return $this->fatto('Ora inserita.'.($divisa ? ' La classe è divisa in due e nessun gruppo ha un\'altra aula: indicane una per quello con meno studenti.'.($libere->isEmpty() ? ' A quell\'ora però non ce ne sono di libere.' : ' Libere a quell\'ora: '.$libere->take(5)->join(', ').'.') : '').($aula?->posti && $alunni > $aula->posti ? " Attenzione: {$aula->nome} ha {$aula->posti} posti per $alunni studenti." : ''));
    }

    public function eliminaOrario(OrarioLezione $orario)
    {
        $orario->delete();

        return $this->fatto('Ora rimossa.');
    }
}
