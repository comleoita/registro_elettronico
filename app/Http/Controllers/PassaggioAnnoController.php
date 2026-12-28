<?php

namespace App\Http\Controllers;

use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\Indirizzo;
use App\Models\Passaggio;
use App\Models\Plesso;
use App\Models\Scrutinio;
use App\Services\PassaggioAnno;
use App\Support\TipoScuola;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PassaggioAnnoController extends Controller
{
    public function __construct(private PassaggioAnno $passaggio) {}

    private function bozza(): AnnoScolastico
    {
        return $this->passaggio->bozza() ?? abort(404, 'Il nuovo anno non è ancora in preparazione.');
    }

    public function index()
    {
        abort_unless($corrente = anno_corrente(), 422, 'Definire prima l\'anno scolastico corrente.');
        $bozza = $this->passaggio->bozza();
        if (! $bozza) {
            return view('passaggio.prepara', ['corrente' => $corrente, 'proposta' => $this->passaggio->proposta(), 'annullabile' => $this->passaggio->annullabile()]);
        }
        $passaggi = Passaggio::where('anno_scolastico_id', $bozza->id)->get();

        return view('passaggio.index', [
            'corrente' => $corrente, 'bozza' => $bozza->load('periodi'), 'passaggi' => $passaggi, 'perClasse' => $passaggi->groupBy('da_classe_id'), 'nuovi' => $passaggi->countBy('classe_id'),
            'classi' => Classe::correnti()->with('scrutini.periodo')->get(),
            'nuove' => $bozza->classi()->with(['precedente', 'coordinatore'])->withSum('cattedre', 'ore_settimanali')->withCount('cattedre')->orderBy('ordine')->orderBy('anno')->orderBy('sezione')->get(),
            'indirizzi' => Indirizzo::sceglibili()->get(), 'controlli' => $this->passaggio->controlli($bozza),
        ]);
    }

    public function prepara(Request $request)
    {
        abort_if(! anno_corrente() || $this->passaggio->bozza(), 422);
        $dati = $request->validate([
            'nome' => ['required', 'regex:/^\d{4}\/\d{4}$/', fn ($a, $v, $no) => (int) substr($v, 5) === (int) $v + 1 || $no('Scrivi due anni consecutivi, per esempio 2027/2028.')],
            'inizio' => 'required|date|after:'.anno_corrente()->fine->format('Y-m-d'), 'fine' => 'required|date|after:inizio', 'fine_primo' => 'required|date|after:inizio|before:fine', 'cattedre' => 'nullable|boolean',
        ], ['inizio.after' => 'Le lezioni devono iniziare dopo la fine dell\'anno in corso.']);
        $this->passaggio->prepara($dati);

        return $this->fatto('Nuovo anno in preparazione. L\'anno in corso non è cambiato.', 'passaggio.index');
    }

    public function elimina()
    {
        $this->passaggio->elimina($this->bozza());

        return $this->fatto('Preparazione eliminata.', 'passaggio.index');
    }

    public function aggiorna()
    {
        $this->passaggio->ricalcola($this->bozza());

        return $this->fatto('Destinazioni aggiornate con gli scrutini. Le scelte fatte a mano sono rimaste.');
    }

    public function classe(Classe $classe)
    {
        $bozza = $this->bozza();
        abort_unless($classe->anno_scolastico_id === anno_corrente()->id, 404);
        $scrutinio = Scrutinio::with('esiti')->where('classe_id', $classe->id)->whereRelation('periodo', 'finale', true)->first();
        $nuove = $bozza->classi()->orderBy('ordine')->orderBy('anno')->orderBy('sezione')->get();

        return view('passaggio.classe', ['classe' => $classe, 'bozza' => $bozza, 'nuove' => $nuove, 'esiti' => $scrutinio?->chiuso() ? $scrutinio->esiti->keyBy('alunno_id') : collect(), 'prossima' => $this->passaggio->successiva($classe, $nuove),
            'passaggi' => Passaggio::with(['alunno', 'classe'])->where('anno_scolastico_id', $bozza->id)->where('da_classe_id', $classe->id)->get()->sortBy('alunno.nominativo')]);
    }

    public function sposta(Request $request, Classe $classe)
    {
        $bozza = $this->bozza();
        $dati = $request->validate([
            'passaggi' => 'required|array|max:60', 'passaggi.*' => 'integer',
            'destinazione' => ['required', fn ($a, $v, $no) => $v === 'esce' || $bozza->classi()->whereKey($v)->exists() || $no('Scegli una classe del nuovo anno.')],
        ], ['passaggi.required' => 'Scegli almeno uno studente.', 'destinazione.required' => 'Scegli dove andranno.']);
        $passaggi = Passaggio::with('daClasse')->where('anno_scolastico_id', $bozza->id)->where('da_classe_id', $classe->id)->whereIn('id', $dati['passaggi'])->get();
        abort_unless($passaggi->isNotEmpty(), 422);
        $this->passaggio->sposta($bozza, $passaggi, $dati['destinazione'] === 'esce' ? null : Classe::find($dati['destinazione']));

        return $this->fatto($passaggi->count() === 1 ? 'Destinazione salvata.' : $passaggi->count().' studenti aggiornati.');
    }

    public function aggiungiClasse(Request $request)
    {
        $bozza = $this->bozza();
        $dati = $request->validate(['ordine' => ['required', Rule::in(array_keys(TipoScuola::ordini()))], 'anno' => 'required|integer|between:1,5', 'sezione' => 'required|string|max:10', 'ore_settimanali' => 'required|integer|between:10,50', 'sede' => ['nullable', Rule::in(array_keys(Plesso::scelte()))],
            'indirizzo_id' => ['nullable', function ($a, $v, $no) use ($request, $bozza) {
                $i = Indirizzo::find($v);
                $i && $i->ordine === $request->ordine && $i->valePer((int) $request->anno, $bozza->inizio->year) || $no('L\'indirizzo scelto non è previsto per questo anno di corso.');
            }]]);
        if ($bozza->classi()->where(collect($dati)->only(['ordine', 'anno', 'sezione'])->all())->where('indirizzo_id', $dati['indirizzo_id'] ?? null)->where('sede', $dati['sede'] ?? null)->exists()) {
            return back()->withInput()->withErrors('Questa classe c\'è già.');
        }
        $bozza->classi()->create($dati + ['indirizzo' => isset($dati['indirizzo_id']) ? preg_replace('/ \(nuovo ordinamento\)$/', '', Indirizzo::find($dati['indirizzo_id'])->nome) : null]);

        return $this->fatto('Classe aggiunta al nuovo anno.');
    }

    public function eliminaClasse(Classe $classe)
    {
        abort_unless($classe->anno_scolastico_id === $this->bozza()->id, 404);
        // Chi doveva andarci torna "da decidere".
        Passaggio::where('classe_id', $classe->id)->update(['classe_id' => null, 'esito' => 'decidere', 'manuale' => false]);
        $classe->delete();

        return $this->fatto('Classe tolta dal nuovo anno.');
    }

    public function attiva(Request $request)
    {
        $bozza = $this->bozza();
        $request->validate(['conferma' => ['required', Rule::in([$bozza->nome])]], ['conferma.*' => "Per confermare scrivi {$bozza->nome}."]);
        $this->passaggio->attiva($bozza, $request->boolean('disattiva'));

        return $this->fatto("L'anno {$bozza->nome} è in corso.", 'passaggio.index');
    }

    public function annulla()
    {
        $anno = $this->passaggio->annulla();

        return $this->fatto("Passaggio annullato: è di nuovo in corso l'anno {$anno->nome}.", 'passaggio.index');
    }
}
