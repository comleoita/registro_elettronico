<?php

namespace App\Http\Controllers;

use App\Models\Assemblea;
use App\Models\Impostazione;
use App\Models\LogAttivita;
use App\Models\OraLezione;
use App\Services\Assemblee;
use App\Services\Azioni\Assemblee as Azioni;
use Illuminate\Http\Request;

/** Assemblee degli studenti: le chiedono i rappresentanti, le approva la dirigenza. */
class AssembleaController extends Controller
{
    public function __construct(private Assemblee $regole, private Azioni $azioni) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $q = Assemblea::with(['classe', 'autore'])->visibili($u)->where('anno_scolastico_id', anno_corrente()?->id);

        return view('moduli.assemblee.index', [
            'attesa' => (clone $q)->where('stato', 'inviata')->orderBy('data')->get(),
            'altre' => $q->where('stato', '!=', 'inviata')->orderByDesc('data')->paginate(30),
            'chiede' => $this->regole->puoChiedere($u),
        ]);
    }

    public function create(Request $request)
    {
        $u = $request->user();
        abort_unless($this->regole->puoChiedere($u), 403);
        $classi = $this->regole->classi($u);

        return view('moduli.assemblee.form', [
            'per' => $classi->mapWithKeys(fn ($c) => [$c->id => 'Classe '.$c->nome])->all() + ($this->regole->istituto($u) ? ['istituto' => 'Istituto'] : []),
            'docenti' => $classi->mapWithKeys(fn ($c) => [$c->id => $this->regole->docenti($c)]),
            'ore' => OraLezione::orderBy('numero')->pluck('numero'),
            'dal' => today()->addDays(Assemblee::preavviso()), 'al' => Assemblee::ultimoGiorno(),
        ]);
    }

    public function store(Request $request)
    {
        return $this->prosegui($this->azioni->chiedi($request));
    }

    public function show(Request $request, Assemblea $assemblea)
    {
        abort_unless(Assemblea::visibili($request->user())->whereKey($assemblea->id)->exists(), 403);
        $assemblea->load(['classe', 'autore', 'decisore']);
        $decide = $assemblea->stato === 'inviata' && $request->user()->dirigenza();

        return view('moduli.assemblee.show', ['a' => $assemblea, 'decide' => $decide, 'avvertenze' => $decide ? $this->regole->avvertenze($assemblea) : [], 'impedimento' => $decide ? $this->regole->impedimento($assemblea, false) : null]);
    }

    public function decidi(Request $request, Assemblea $assemblea)
    {
        return $this->prosegui($this->azioni->decidi($request, $assemblea));
    }

    public function annulla(Request $request, Assemblea $assemblea)
    {
        return $this->prosegui($this->azioni->annulla($request, $assemblea));
    }

    public function regole(Request $request)
    {
        $giorni = $request->validate(['preavviso' => 'required|integer|between:0,60'])['preavviso'];
        Impostazione::scrivi('assemblee_preavviso', (string) $giorni);
        LogAttivita::scrivi('impostazioni', null, ['assemblee_preavviso' => $giorni]);

        return $this->fatto('Preavviso salvato.');
    }
}
