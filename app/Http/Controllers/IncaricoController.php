<?php

namespace App\Http\Controllers;

use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\Incarico;
use App\Models\Modello;
use App\Models\Plesso;
use App\Models\Protocollo\Regola;
use App\Models\User;
use App\Services\DecretiIncarico;
use App\Services\EsportaTabella;
use App\Services\ScuolaLavoro;
use App\Support\ModuliRegistro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Incarichi e rappresentanti eletti. Chi riceve permessi in più, come il responsabile BES e i referenti FSL, lo nomina solo la dirigenza. */
class IncaricoController extends Controller
{
    private const SECONDO_GRADO = ['rappresentante_studenti', 'fsl_classe'];

    private function elenco(Request $request)
    {
        return Incarico::with(['user', 'classe', 'annoScolastico', 'nomina.protocolli', 'protocolli'])->select('incarichi.*')->join('users', 'users.id', '=', 'incarichi.user_id')
            ->when($request->query('tipo'), fn ($q, $t) => $q->where('incarichi.tipo', $t))
            ->when($request->integer('classe'), fn ($q, $id) => $q->where('incarichi.classe_id', $id))
            ->when($request->integer('anno'), fn ($q, $id) => $q->where('incarichi.anno_scolastico_id', $id))
            ->when(! $request->boolean('cessati') && ! $request->integer('anno'), fn ($q) => $q->attivi())
            ->when(trim((string) $request->query('q')), function ($q, $testo) {
                foreach (array_filter(explode(' ', $testo)) as $p) {
                    $q->where(fn ($w) => $w->where('users.cognome', 'like', "%$p%")->orWhere('users.nome', 'like', "%$p%")->orWhere('incarichi.titolo', 'like', "%$p%"));
                }
            })->orderBy('incarichi.tipo')->orderBy('incarichi.classe_id')->orderBy('users.cognome')->orderBy('users.nome');
    }

    public function index(Request $request)
    {
        $classi = Classe::correnti()->get();
        $conta = Incarico::attivi()->whereNotNull('classe_id')->get(['classe_id', 'tipo'])->countBy(fn ($i) => $i->classe_id.'-'.$i->tipo);
        $scoperte = $classi->map(fn ($c) => ['classe' => $c, 'manca' => collect(Incarico::PREVISTI[$c->ordine] ?? ['rappresentante_genitori' => 1])->map(fn ($n, $t) => $n - ($conta[$c->id.'-'.$t] ?? 0))->filter(fn ($n) => $n > 0)])->filter(fn ($r) => $r['manca']->isNotEmpty());

        return view('incarichi.index', ['incarichi' => $this->elenco($request)->paginate(30)->withQueryString(), 'classi' => $classi, 'anni' => AnnoScolastico::orderByDesc('inizio')->pluck('nome', 'id'), 'scoperte' => $scoperte]);
    }

    public function esporta(Request $request, string $formato, EsportaTabella $esporta)
    {
        return $esporta->risposta($formato, 'Incarichi e rappresentanti', ['Incarico', 'Nominativo', 'Classe', 'Anno scolastico', 'Dal', 'Al'],
            $this->elenco($request)->get()->map(fn ($i) => [$i->nome, $i->user->nominativo, $i->classe?->nome, $i->annoScolastico->nome, $i->dal->format('d/m/Y'), $i->al?->format('d/m/Y')]));
    }

    /** Tipi che l'utente può assegnare. */
    private function tipi(User $u): array
    {
        return array_filter(array_diff_key(Incarico::nomi(), array_flip(ModuliRegistro::incarichiSpenti())), fn ($t) => Incarico::puoDare($u, $t), ARRAY_FILTER_USE_KEY);
    }

    /** Persone che possono ricevere l'incarico. */
    private function candidati(string $tipo, ?Classe $classe)
    {
        $oggi = today()->format('Y-m-d');
        $iscritto = fn ($q) => $q->where('classe_id', $classe?->id)->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi));

        return User::where('attivo', true)->whereIn('ruolo', Incarico::TIPI[$tipo][1])
            ->when(in_array($tipo, ['responsabile_bes', 'fsl_istituto', 'fsl_classe', 'erasmus'], true), fn ($q) => $q->whereHas('docente'))
            ->when($tipo === 'rappresentante_studenti', fn ($q) => $q->whereHas('alunno.iscrizioni', $iscritto))
            ->when($tipo === 'rappresentante_genitori', fn ($q) => $q->whereHas('genitore.alunni.iscrizioni', $iscritto))
            ->orderBy('cognome')->orderBy('nome');
    }

    public function create(Request $request)
    {
        $tipi = $this->tipi($request->user());
        $tipo = isset($tipi[$request->query('tipo')]) ? $request->query('tipo') : null;
        $classi = Classe::correnti()->get()->when(in_array($tipo, self::SECONDO_GRADO, true), fn ($c) => $c->where('ordine', 'secondo_grado'))->when($tipo === 'fsl_classe', fn ($c) => $c->filter(fn ($x) => app(ScuolaLavoro::class)->nelTriennio($x)));
        $diClasse = $tipo && Incarico::TIPI[$tipo][2];
        $classe = $diClasse ? $classi->firstWhere('id', $request->integer('classe')) : null;
        $q = trim((string) $request->query('q'));
        $persone = null;
        if ($tipo && (! $diClasse || $classe)) {
            $query = $this->candidati($tipo, $classe);
            foreach (array_filter(explode(' ', $q)) as $p) {
                $query->where(fn ($w) => $w->where('cognome', 'like', "%$p%")->orWhere('nome', 'like', "%$p%"));
            }
            $persone = $query->with(['alunno.iscrizioneCorrente.classe'])->limit(61)->get();
        }

        $protocolla = Regola::per('nomina_incarico')->modo === 'automatico';
        $titoli = Incarico::whereNotNull('titolo')->distinct()->orderBy('titolo')->limit(100)->pluck('titolo');

        return view('incarichi.nuovo', compact('tipi', 'tipo', 'classi', 'classe', 'diClasse', 'persone', 'q', 'protocolla', 'titoli'));
    }

    public function store(Request $request, DecretiIncarico $decreti)
    {
        abort_unless(anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');
        $tipi = $this->tipi($request->user());
        $dati = $request->validate(['tipo' => ['required', Rule::in(array_keys(Incarico::TIPI))], 'titolo' => 'exclude_unless:tipo,altro|required|string|max:150', 'classe_id' => 'nullable|integer', 'sede' => ['exclude_unless:tipo,sub_consegnatario', 'required', Rule::in(array_keys(Plesso::scelte()))], 'persone' => 'required|array|max:20', 'persone.*' => 'integer', 'dal' => 'required|date', 'al' => 'nullable|date|after_or_equal:dal', 'note' => 'nullable|string|max:200', 'modello_id' => Modello::regola('decreto_incarico')], ['sede.required' => 'Scegli il plesso.', 'persone.required' => 'Scegli almeno una persona.', 'titolo.required' => 'Scrivi il nome dell\'incarico.']);
        $this->consenti(isset($tipi[$dati['tipo']]));
        $classe = null;
        if (Incarico::TIPI[$dati['tipo']][2]) {
            $classe = Classe::correnti()->find($dati['classe_id'] ?? 0);
            if (! $classe || (in_array($dati['tipo'], self::SECONDO_GRADO, true) && $classe->ordine !== 'secondo_grado') || ($dati['tipo'] === 'fsl_classe' && ! app(ScuolaLavoro::class)->nelTriennio($classe))) {
                return back()->withInput()->withErrors('Scegli una classe adatta a questo incarico.');
            }
        }
        $utenti = $this->candidati($dati['tipo'], $classe)->whereIn('id', $dati['persone'])->get();
        if ($utenti->count() !== count(array_unique($dati['persone']))) {
            return back()->withInput()->withErrors('Una delle persone scelte non può ricevere questo incarico.');
        }
        $gia = Incarico::with('user')->attivi()->where('tipo', $dati['tipo'])->where('classe_id', $classe?->id)->when($dati['titolo'] ?? null, fn ($q, $t) => $q->where('titolo', $t))->when($dati['sede'] ?? null, fn ($q, $t) => $q->where('sede', $t))->whereIn('user_id', $utenti->pluck('id'))->first();
        if ($gia) {
            return back()->withInput()->withErrors("{$gia->user->nominativo} ha già questo incarico.");
        }
        $nuovi = DB::transaction(fn () => $utenti->map(fn ($x) => Incarico::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => $dati['tipo'], 'titolo' => $dati['titolo'] ?? null, 'user_id' => $x->id, 'classe_id' => $classe?->id, 'sede' => $dati['sede'] ?? null, 'dal' => $dati['dal'], 'al' => $dati['al'] ?? null, 'note' => $dati['note'] ?? null, 'modello_id' => $dati['modello_id'] ?? null, 'autore_id' => $request->user()->id])));
        $esito = $decreti->emetti($nuovi, $request->boolean('invia'), $request->boolean('protocolla'));
        $previsti = $classe ? (Incarico::PREVISTI[$classe->ordine][$dati['tipo']] ?? null) : null;
        $ora = $classe ? Incarico::attivi()->where('tipo', $dati['tipo'])->where('classe_id', $classe->id)->count() : 0;

        return $this->fatto('Incarico registrato.'.$esito.($previsti && $ora > $previsti ? " Attenzione: in {$classe->nome} ora sono $ora, di norma ne sono previsti $previsti. Chiudi l'incarico di chi è decaduto." : ''), 'incarichi.index', ['tipo' => $dati['tipo']]);
    }

    /** Decreto di un incarico già registrato, oppure invio e protocollo decisi in un secondo momento. */
    public function emetti(Request $request, Incarico $incarico, DecretiIncarico $decreti)
    {
        $this->autorizza($request, $incarico);
        abort_if($incarico->nomina_id, 422, 'Chi è stato eletto ha già il decreto delle elezioni.');
        $incarico->update($request->validate(['modello_id' => Modello::regola('decreto_incarico')]));

        return $this->fatto('Decreto pronto.'.$decreti->emetti(collect([$incarico]), $request->boolean('invia'), $request->boolean('protocolla')));
    }

    public function decreto(Request $request, Incarico $incarico, DecretiIncarico $decreti)
    {
        $u = $request->user();
        $this->consenti(($incarico->user_id === $u->id && $incarico->inviato_il) || ($u->gestione() && isset($this->tipi($u)[$incarico->tipo])));
        abort_unless($incarico->decreto, 404);

        return $decreti->scarica($incarico);
    }

    private function autorizza(Request $request, Incarico $i): void
    {
        $this->consenti(isset($this->tipi($request->user())[$i->tipo]));
    }

    public function update(Request $request, Incarico $incarico)
    {
        $this->autorizza($request, $incarico);
        $prima = $incarico->only(['dal', 'al', 'note']);
        $incarico->update($request->validate(['dal' => 'required|date', 'al' => 'nullable|date|after_or_equal:dal', 'note' => 'nullable|string|max:200']));

        // Il decreto già emesso resta com'è: chiudere l'incarico non riscrive l'atto di nomina.
        $cambiato = $incarico->decreto && ($prima['dal'] != $incarico->dal || $prima['note'] !== $incarico->note);

        return $this->fatto('Incarico aggiornato.'.($cambiato ? ' Il decreto già emesso non cambia: se serve, da "Decreto" ne prepari uno nuovo.' : ''));
    }

    public function destroy(Request $request, Incarico $incarico, DecretiIncarico $decreti)
    {
        $this->autorizza($request, $incarico);
        $annullati = $decreti->elimina($incarico, $request->user());

        return $this->fatto('Incarico eliminato.'.($annullati ? ' Nel protocollo il decreto resta, annullato.' : ''));
    }
}
