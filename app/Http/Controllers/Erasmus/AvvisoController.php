<?php

namespace App\Http\Controllers\Erasmus;

use App\Http\Controllers\Controller;
use App\Models\Classe;
use App\Models\Erasmus\Avviso;
use App\Models\Erasmus\Candidatura;
use App\Models\Erasmus\Progetto;
use App\Models\Modello;
use App\Services\Erasmus\Atti;
use App\Services\Erasmus\Selezione;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Avvisi di selezione, candidature e graduatorie. */
class AvvisoController extends Controller
{
    public function __construct(private Selezione $selezione, private Atti $atti) {}

    /** Criteri di partenza: la scuola li cambia secondo le delibere. */
    private const CRITERI = [
        'alunni' => [['nome' => 'Motivazione', 'massimo' => 30], ['nome' => 'Conoscenza della lingua', 'massimo' => 25], ['nome' => 'Impegno e comportamento', 'massimo' => 20], ['nome' => 'Minori opportunità', 'massimo' => 15], ['nome' => 'Prima esperienza all\'estero con la scuola', 'massimo' => 10]],
        'altri' => [['nome' => 'Motivazione e ricaduta sulla scuola', 'massimo' => 30], ['nome' => 'Certificazioni linguistiche', 'massimo' => 25], ['nome' => 'Partecipazione a progetti europei ed eTwinning', 'massimo' => 25], ['nome' => 'Permanenza nella scuola', 'massimo' => 20]],
    ];

    private function dati(Request $request, Progetto $p): array
    {
        $request->merge(['criteri' => array_values(array_filter((array) $request->input('criteri'), fn ($c) => filled($c['nome'] ?? null)))]);
        $dati = $request->validate([
            'titolo' => 'required|string|max:200', 'destinatari' => ['required', Rule::in(array_keys(Avviso::DESTINATARI))], 'classi' => 'nullable|array', 'classi.*' => 'integer', 'mobilita_id' => ['nullable', 'integer', Rule::exists('erasmus_mobilita', 'id')->where('progetto_id', $p->id)],
            'posti' => 'required|integer|between:1,500', 'scade_il' => 'required|date|after_or_equal:today', 'soglia' => 'nullable|numeric|between:0,1000', 'reclami_giorni' => 'required|integer|between:1,30',
            'criteri' => 'required|array|min:1|max:12', 'criteri.*.nome' => 'required|string|max:150', 'criteri.*.massimo' => 'required|numeric|between:0.5,100', 'testo' => 'nullable|string|max:200000', 'modello_id' => Modello::regola('avviso_erasmus'),
        ], ['criteri.required' => 'Scrivi almeno un criterio con il suo punteggio.']);
        $dati['criteri'] = array_map(fn ($c) => ['nome' => $c['nome'], 'massimo' => (float) $c['massimo']], $dati['criteri']);
        $dati['classi'] = $dati['destinatari'] === 'alunni' ? (array_map('intval', $dati['classi'] ?? []) ?: null) : null;
        $dati['soglia'] ??= 0;

        return $dati;
    }

    private function form(Avviso $a, Progetto $p)
    {
        abort_if($p->etwinning(), 404);

        return view('erasmus.avvisi.form', ['a' => $a, 'p' => $p, 'classi' => Classe::correnti()->get()->pluck('nome', 'id'), 'mobilita' => $p->mobilita()->where('stato', 'programmata')->get()->mapWithKeys(fn ($m) => [$m->id => "{$m->titolo} ({$m->periodo})"])]);
    }

    public function create(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->gestisce($request->user()));
        $m = $progetto->mobilita()->find($request->integer('mobilita'));
        $a = new Avviso(['destinatari' => $request->query('per') === 'personale' || ($m && $m::TIPI[$m->tipo][1] === 'personale') ? 'personale' : 'alunni', 'posti' => 10, 'scade_il' => today()->addWeeks(2), 'reclami_giorni' => 5, 'soglia' => 0, 'mobilita_id' => $m?->id, 'titolo' => $m?->titolo]);
        $a->criteri = self::CRITERI[$a->destinatari === 'alunni' ? 'alunni' : 'altri'];

        return $this->form($a, $progetto);
    }

    public function store(Request $request, Progetto $progetto)
    {
        $this->consenti($progetto->gestisce($request->user()) && ! $progetto->etwinning());
        $dati = $this->dati($request, $progetto);
        $a = new Avviso(array_diff_key($dati, ['modello_id' => 1, 'testo' => 1]) + ['progetto_id' => $progetto->id, 'autore_id' => $request->user()->id]);
        $a->testo = $this->atti->avviso($a, $dati['modello_id'] ?? null);
        $a->save();

        return $this->fatto('Avviso preparato in bozza: rileggi il testo e poi pubblicalo.', 'erasmus.avvisi.edit', $a);
    }

    public function edit(Request $request, Avviso $avviso)
    {
        $this->consenti($avviso->progetto->gestisce($request->user()));
        abort_if($avviso->pubblicato_il, 422, 'L\'avviso è pubblicato: chi si è candidato ha letto questo testo.');

        return $this->form($avviso, $avviso->progetto);
    }

    public function update(Request $request, Avviso $avviso)
    {
        $this->consenti($avviso->progetto->gestisce($request->user()));
        abort_if($avviso->pubblicato_il, 422, 'L\'avviso è pubblicato: chi si è candidato ha letto questo testo.');
        $dati = $this->dati($request, $avviso->progetto);
        $avviso->fill(array_diff_key($dati, ['modello_id' => 1, 'testo' => 1]));
        // Se cambiano i dati il testo si può rifare dal modello.
        $avviso->unsetRelation('mobilita');
        $avviso->testo = $request->boolean('rifai') || blank($dati['testo'] ?? null) ? $this->atti->avviso($avviso, $dati['modello_id'] ?? null) : $dati['testo'];
        $avviso->save();

        return $this->fatto('Bozza salvata.', 'erasmus.avvisi.show', $avviso);
    }

    public function destroy(Request $request, Avviso $avviso)
    {
        $this->consenti($avviso->progetto->gestisce($request->user()));
        if ($avviso->pubblicato_il) {
            return back()->withErrors('Un avviso pubblicato non si elimina.');
        }
        $p = $avviso->progetto_id;
        $avviso->delete();

        return $this->fatto('Bozza eliminata.', 'erasmus.progetti.show', [$p, 'selezioni']);
    }

    public function show(Request $request, Avviso $avviso)
    {
        $u = $request->user();
        $avviso->load(['progetto.persone', 'mobilita.partner']);
        $this->consenti($avviso->vede($u));
        $valuta = $avviso->valuta($u);
        $gestisce = $avviso->progetto->gestisce($u);
        $tutte = $valuta || $avviso->progetto->contabilita($u);
        $mie = $avviso->candidature()->di($u)->with(['alunno', 'user', 'documenti'])->get();
        $chi = $avviso->stato === 'aperto' ? ($avviso->destinatari === 'alunni' ? $avviso->alunniDi($u) : collect($avviso->per($u) ? [$u] : [])) : collect();

        return view('erasmus.avvisi.show', [
            'a' => $avviso, 'gestisce' => $gestisce, 'valuta' => $valuta, 'tutte' => $tutte, 'mie' => $mie, 'chi' => $chi,
            'elenco' => $tutte && $avviso->pubblicato_il ? ($avviso->stato === 'aperto' ? $avviso->candidature()->whereNull('ritirata_il')->with(['alunno.iscrizioneCorrente.classe', 'user'])->get()->sortBy('nominativo') : $this->ordinate($avviso)) : collect(),
        ]);
    }

    private function ordinate(Avviso $a)
    {
        return $a->graduatoria_il ? $a->candidature()->valide()->with(['alunno.iscrizioneCorrente.classe', 'user'])->orderByRaw('posizione is null')->orderBy('posizione')->get() : $this->selezione->ordina($a);
    }

    public function fase(Request $request, Avviso $avviso, string $fase)
    {
        $this->consenti($avviso->progetto->gestisce($request->user()));
        $this->selezione->$fase($avviso);

        return $this->fatto(['pubblica' => 'Avviso pubblicato: gli interessati sono stati avvisati.', 'graduatoria' => 'Graduatoria provvisoria pubblicata.', 'rivedi' => 'La graduatoria è di nuovo in valutazione.', 'definitiva' => 'Graduatoria definitiva pubblicata.'.($avviso->mobilita_id ? ' Gli ammessi sono fra i partecipanti della mobilità.' : '')][$fase]);
    }

    public function candida(Request $request, Avviso $avviso)
    {
        $u = $request->user();
        $alunno = $avviso->destinatari === 'alunni' ? $avviso->alunniDi($u)->firstWhere('id', $request->integer('alunno_id')) : null;
        $this->consenti($avviso->pubblicato_il && ($alunno || ($avviso->destinatari !== 'alunni' && $avviso->per($u))));
        $dati = $request->validate(['motivazione' => 'required|string|max:5000', 'lingue' => 'nullable|string|max:300', 'titoli' => 'nullable|string|max:5000', 'esigenze' => 'nullable|string|max:2000', 'informativa' => 'accepted'], ['informativa.accepted' => 'Conferma di aver letto l\'avviso e le informazioni sui dati personali.']);
        unset($dati['informativa']);
        $c = $this->selezione->candida($avviso, $dati, $u, $alunno);

        return $this->fatto($c->confermata_il ? "Candidatura inviata. Il codice è {$c->codice}: lo ritrovi nella graduatoria." : 'Candidatura preparata. Vale solo dopo la conferma di un genitore, che ha ricevuto un avviso.');
    }

    public function conferma(Request $request, Candidatura $candidatura)
    {
        $this->consenti($candidatura->firma($request->user()));
        $this->selezione->conferma($candidatura, $request->user());

        return $this->fatto('Candidatura confermata.');
    }

    public function rinuncia(Request $request, Candidatura $candidatura)
    {
        $u = $request->user();
        $gestisce = $candidatura->avviso->progetto->gestisce($u);
        $this->consenti($candidatura->firma($u) || $gestisce);
        $subentra = $this->selezione->rinuncia($candidatura);

        return $this->fatto('Rinuncia registrata.'.($subentra && $gestisce ? " Subentra {$subentra->nominativo}." : ''));
    }

    public function valuta(Request $request, Candidatura $candidatura)
    {
        $a = $candidatura->avviso;
        $this->consenti($a->valuta($request->user()));
        $regole = ['nota' => 'nullable|string|max:500', 'precedenza' => 'nullable|integer|between:1,999'];
        foreach ($a->criteri as $i => $c) {
            $regole["punti.$i"] = ['nullable', Rule::requiredIf(! $request->boolean('esclusa')), 'numeric', 'min:0', 'max:'.$c['massimo']];
        }
        $dati = $request->validate($regole, ['punti.*.max' => 'Un punteggio supera il massimo del criterio.', 'punti.*.required' => 'Scrivi un punteggio per ogni criterio.']);
        $esclusa = $request->boolean('esclusa');
        if ($esclusa && blank($dati['nota'] ?? null)) {
            return back()->withInput()->withErrors(['nota' => 'Scrivi il motivo dell\'esclusione.']);
        }
        $this->selezione->valuta($candidatura, array_map(floatval(...), $dati['punti'] ?? []), ['nota' => $dati['nota'] ?? null, 'precedenza' => $dati['precedenza'] ?? null, 'esclusa' => $esclusa]);

        return $this->fatto('Valutazione salvata.');
    }

    public function candidatura(Request $request, Candidatura $candidatura)
    {
        $this->consenti($candidatura->vede($request->user()));

        return Pdf::loadView('pdf.erasmus.candidatura', ['c' => $candidatura])->stream("candidatura-{$candidatura->codice}.pdf");
    }

    public function pdf(Request $request, Avviso $avviso)
    {
        $this->consenti($avviso->vede($request->user()));

        return Pdf::loadView('pdf.erasmus.avviso', ['a' => $avviso])->stream('avviso.pdf');
    }

    public function graduatoria(Request $request, Avviso $avviso)
    {
        $this->consenti($avviso->vede($request->user()));
        abort_unless($avviso->graduatoria_il, 404);

        return Pdf::loadView('pdf.erasmus.graduatoria', ['a' => $avviso, 'elenco' => $this->ordinate($avviso)])->stream('graduatoria.pdf');
    }
}
