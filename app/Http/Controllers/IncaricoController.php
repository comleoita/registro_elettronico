<?php

namespace App\Http\Controllers;

use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\Incarico;
use App\Models\User;
use App\Services\EsportaTabella;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Incarichi e rappresentanti eletti. Il responsabile BES, che riceve permessi in più, lo nomina solo la dirigenza. */
class IncaricoController extends Controller
{
    private function elenco(Request $request)
    {
        return Incarico::with(['user', 'classe', 'annoScolastico'])->select('incarichi.*')->join('users', 'users.id', '=', 'incarichi.user_id')
            ->when($request->query('tipo'), fn ($q, $t) => $q->where('incarichi.tipo', $t))
            ->when($request->integer('classe'), fn ($q, $id) => $q->where('incarichi.classe_id', $id))
            ->when($request->integer('anno'), fn ($q, $id) => $q->where('incarichi.anno_scolastico_id', $id))
            ->when(! $request->boolean('cessati') && ! $request->integer('anno'), fn ($q) => $q->attivi())
            ->when(trim((string) $request->query('q')), function ($q, $testo) {
                foreach (array_filter(explode(' ', $testo)) as $p) {
                    $q->where(fn ($w) => $w->where('users.cognome', 'like', "%$p%")->orWhere('users.nome', 'like', "%$p%"));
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
            $this->elenco($request)->get()->map(fn ($i) => [Incarico::TIPI[$i->tipo][0], $i->user->nominativo, $i->classe?->nome, $i->annoScolastico->nome, $i->dal->format('d/m/Y'), $i->al?->format('d/m/Y')]));
    }

    /** Tipi che l'utente può assegnare. */
    private function tipi(User $u): array
    {
        return $u->dirigenza() ? Incarico::nomi() : array_diff_key(Incarico::nomi(), array_flip(Incarico::DELLA_DIRIGENZA));
    }

    /** Persone che possono ricevere l'incarico. */
    private function candidati(string $tipo, ?Classe $classe)
    {
        $oggi = today()->format('Y-m-d');
        $iscritto = fn ($q) => $q->where('classe_id', $classe?->id)->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi));

        return User::where('attivo', true)->whereIn('ruolo', Incarico::TIPI[$tipo][1])
            ->when($tipo === 'responsabile_bes', fn ($q) => $q->whereHas('docente'))
            ->when($tipo === 'rappresentante_studenti', fn ($q) => $q->whereHas('alunno.iscrizioni', $iscritto))
            ->when($tipo === 'rappresentante_genitori', fn ($q) => $q->whereHas('genitore.alunni.iscrizioni', $iscritto))
            ->orderBy('cognome')->orderBy('nome');
    }

    public function create(Request $request)
    {
        $tipi = $this->tipi($request->user());
        $tipo = isset($tipi[$request->query('tipo')]) ? $request->query('tipo') : null;
        $classi = Classe::correnti()->get()->when($tipo === 'rappresentante_studenti', fn ($c) => $c->where('ordine', 'secondo_grado'));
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

        return view('incarichi.nuovo', compact('tipi', 'tipo', 'classi', 'classe', 'diClasse', 'persone', 'q'));
    }

    public function store(Request $request)
    {
        abort_unless(anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');
        $tipi = $this->tipi($request->user());
        $dati = $request->validate(['tipo' => ['required', Rule::in(array_keys(Incarico::TIPI))], 'classe_id' => 'nullable|integer', 'persone' => 'required|array|max:20', 'persone.*' => 'integer', 'dal' => 'required|date', 'al' => 'nullable|date|after_or_equal:dal', 'note' => 'nullable|string|max:200'], ['persone.required' => 'Scegli almeno una persona.']);
        $this->consenti(isset($tipi[$dati['tipo']]));
        $classe = null;
        if (Incarico::TIPI[$dati['tipo']][2]) {
            $classe = Classe::correnti()->find($dati['classe_id'] ?? 0);
            if (! $classe || ($dati['tipo'] === 'rappresentante_studenti' && $classe->ordine !== 'secondo_grado')) {
                return back()->withInput()->withErrors('Scegli una classe adatta a questo incarico.');
            }
        }
        $utenti = $this->candidati($dati['tipo'], $classe)->whereIn('id', $dati['persone'])->get();
        if ($utenti->count() !== count(array_unique($dati['persone']))) {
            return back()->withInput()->withErrors('Una delle persone scelte non può ricevere questo incarico.');
        }
        $gia = Incarico::with('user')->attivi()->where('tipo', $dati['tipo'])->where('classe_id', $classe?->id)->whereIn('user_id', $utenti->pluck('id'))->first();
        if ($gia) {
            return back()->withInput()->withErrors("{$gia->user->nominativo} ha già questo incarico.");
        }
        foreach ($utenti as $x) {
            Incarico::create(['anno_scolastico_id' => anno_corrente()->id, 'tipo' => $dati['tipo'], 'user_id' => $x->id, 'classe_id' => $classe?->id, 'dal' => $dati['dal'], 'al' => $dati['al'] ?? null, 'note' => $dati['note'] ?? null, 'autore_id' => $request->user()->id]);
        }
        $previsti = $classe ? (Incarico::PREVISTI[$classe->ordine][$dati['tipo']] ?? null) : null;
        $ora = $classe ? Incarico::attivi()->where('tipo', $dati['tipo'])->where('classe_id', $classe->id)->count() : 0;

        return $this->fatto('Incarico registrato.'.($previsti && $ora > $previsti ? " Attenzione: in {$classe->nome} ora sono $ora, di norma ne sono previsti $previsti. Chiudi l'incarico di chi è decaduto." : ''), 'incarichi.index', ['tipo' => $dati['tipo']]);
    }

    private function autorizza(Request $request, Incarico $i): void
    {
        $this->consenti(isset($this->tipi($request->user())[$i->tipo]));
    }

    public function update(Request $request, Incarico $incarico)
    {
        $this->autorizza($request, $incarico);
        $incarico->update($request->validate(['dal' => 'required|date', 'al' => 'nullable|date|after_or_equal:dal', 'note' => 'nullable|string|max:200']));

        return $this->fatto('Incarico aggiornato.');
    }

    public function destroy(Request $request, Incarico $incarico)
    {
        $this->autorizza($request, $incarico);
        $incarico->delete();

        return $this->fatto('Incarico eliminato.');
    }
}
