<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\Indirizzo;
use App\Services\Articolazione;
use App\Services\Credenziali;
use App\Services\Frequenza;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClasseController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $classi = Classe::correnti()->with(['coordinatore', 'gruppi'])->withCount(['iscrizioni' => fn ($q) => $q->whereNull('al')])->get();
        if (! $u->gestione()) {
            $classi = $classi->filter(fn ($c) => $u->insegnaIn($c) || $u->coordina($c));
        }

        return view('classi.index', ['classi' => $classi]);
    }

    public function create()
    {
        return view('classi.form', ['classe' => new Classe(['ordine' => 'secondo_grado', 'ore_settimanali' => 30]), 'docenti' => $this->docenti(), 'indirizzi' => Indirizzo::orderBy('id')->get()]);
    }

    public function store(Request $request, Articolazione $articolazione)
    {
        abort_unless(anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');
        $request->merge(['altri_indirizzi' => array_values(array_filter((array) $request->input('altri_indirizzi')))]);
        $dati = $this->valida($request) + ['anno_scolastico_id' => anno_corrente()->id];
        $altri = $request->validate(['altri_indirizzi' => 'array|max:3', 'altri_indirizzi.*' => ['distinct', 'different:indirizzo_id', $this->indirizzoValido($request, anno_corrente()->inizio->year)]],
            ['altri_indirizzi.*.different' => 'Per una classe articolata scegli indirizzi diversi.', 'altri_indirizzi.*.distinct' => 'Per una classe articolata scegli indirizzi diversi.'])['altri_indirizzi'];
        $classe = DB::transaction(function () use ($dati, $altri, $articolazione) {
            $classe = Classe::create($dati);
            if ($altri) {
                $articolazione->crea($classe, [$classe->indirizzo_id, ...$altri]);
            }

            return $classe;
        });

        return $altri ? $this->fatto('Classe articolata creata. Controlla le materie, poi assegna studenti e cattedre.', 'gruppi.index', $classe) : $this->fatto('Classe creata.', 'classi.show', $classe);
    }

    /** L'indirizzo deve valere per l'ordine di scuola e per l'anno in cui la classe ha iniziato il percorso. */
    private function indirizzoValido(Request $request, int $inizio): \Closure
    {
        return function ($attr, $v, $no) use ($request, $inizio) {
            $i = Indirizzo::find($v);
            if (! $i || $i->ordine !== $request->ordine || ! $i->valePer((int) $request->anno, $inizio)) {
                $no('L\'indirizzo scelto non è previsto per questo anno di corso.');
            }
        };
    }

    public function show(Request $request, Classe $classe, Frequenza $frequenza)
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $u->insegnaIn($classe) || $u->coordina($classe));
        $alunni = $classe->alunniIl();

        return view('classi.show', [
            'classe' => $classe->load(['indirizzoStudio.materie', 'gruppi.indirizzoStudio.materie', 'cattedre.docente', 'cattedre.materia', 'cattedre.classeConcorso', 'cattedre.sostituzioni.supplente', 'coordinatore', 'segretario']),
            'alunni' => $alunni,
            'frequenza' => $frequenza->riepilogo($classe, $alunni),
        ]);
    }

    public function edit(Classe $classe)
    {
        return view('classi.form', ['classe' => $classe, 'docenti' => $this->docenti(), 'indirizzi' => Indirizzo::orderBy('id')->get()]);
    }

    public function update(Request $request, Classe $classe)
    {
        $classe->update($this->valida($request, $classe));
        if ($classe->articolata()) {
            $classe->aggiornaDenominazione();
        }

        return $this->fatto('Classe aggiornata.', 'classi.show', $classe);
    }

    public function destroy(Classe $classe)
    {
        if ($classe->iscrizioni()->exists() || $classe->cattedre()->exists()) {
            return back()->withErrors('La classe ha studenti o cattedre: non può essere eliminata.');
        }
        $classe->delete();

        return $this->fatto('Classe eliminata.', 'classi.index');
    }

    private function docenti()
    {
        return Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get();
    }

    private function valida(Request $request, ?Classe $classe = null): array
    {
        $request->merge(['sezione' => strtoupper((string) $request->sezione)]);

        $inizio = ($classe?->annoScolastico ?? anno_corrente())->inizio->year;
        $dati = $request->validate([
            'anno' => 'required|integer|min:1|max:5',
            'sezione' => ['required', 'alpha_num', 'max:6', Rule::unique('classi')->ignore($classe)->where('anno', $request->anno)->where('ordine', $request->ordine)->where('anno_scolastico_id', $classe->anno_scolastico_id ?? anno_corrente()?->id)],
            'ordine' => ['required', Rule::in(array_keys(config('registro.ordini')))],
            'indirizzo_id' => ['required', $this->indirizzoValido($request, $inizio)],
            'indirizzo' => 'nullable|string|max:120',
            'sede' => 'nullable|string|max:80',
            'aula_id' => 'nullable|exists:aule,id',
            'ore_settimanali' => 'required|integer|min:20|max:45',
            'coordinatore_id' => 'nullable|exists:docenti,id',
            'segretario_id' => 'nullable|exists:docenti,id',
        ], ['indirizzo_id.required' => 'Scegli l\'indirizzo di studio.']);
        $dati['indirizzo'] = ($dati['indirizzo'] ?? null) ?: mb_substr(preg_replace('/ \(nuovo ordinamento\)$/', '', Indirizzo::find($dati['indirizzo_id'])->nome), 0, 120);

        return $dati;
    }

    /** Rigenera le credenziali della classe e produce le lettere da consegnare: le password non vengono conservate in chiaro. */
    public function credenziali(Request $request, Classe $classe, Credenziali $credenziali)
    {
        $solo = $request->validate(['chi' => 'required|in:studenti,genitori'])['chi'];
        $soloNuovi = ! $request->boolean('rigenera');
        $persone = $classe->alunniIl()->load(['genitori.user', 'user'])
            ->flatMap(fn (Alunno $a) => $solo === 'studenti' ? [$a] : $a->genitori)->unique('id')
            ->when($soloNuovi, fn ($p) => $p->whereNull('user_id'));
        if ($persone->isEmpty()) {
            return back()->withErrors('Nessuna nuova utenza da creare per questa classe.');
        }
        $lettere = DB::transaction(fn () => $persone->map(fn ($p) => $credenziali->genera($p))->values());

        return Pdf::loadView('pdf.credenziali', ['lettere' => $lettere, 'classe' => $classe])->download("credenziali-$solo-{$classe->anno}{$classe->sezione}.pdf");
    }
}
