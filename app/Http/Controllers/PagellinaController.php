<?php

namespace App\Http\Controllers;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\LetturaScrutinio;
use App\Models\Pagellina;
use App\Models\Periodo;
use App\Models\User;
use App\Services\LettureScrutinio;
use App\Services\Pagelline;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Pagelline infraperiodo: le preparano il coordinatore e la dirigenza, le leggono genitori e studenti. */
class PagellinaController extends Controller
{
    public function __construct(private Pagelline $pagelline, private LettureScrutinio $letture) {}

    private function classi(User $u): Collection
    {
        return Classe::correnti()->get()->filter(fn ($c) => $u->vedeVotiClasse($c))->values();
    }

    private function accesso(Request $request, Pagellina $p): void
    {
        $this->consenti($request->user()->vedeVotiClasse($p->classe));
    }

    private function bozza(Request $request, Pagellina $p): void
    {
        $this->accesso($request, $p);
        abort_if($p->pubblicata_il !== null, 422, 'La pagellina è già pubblicata: ritirala prima di modificarla.');
    }

    public function index(Request $request)
    {
        $classi = $this->classi($request->user());
        $this->consenti($classi->isNotEmpty() || $request->user()->dirigenza());

        return view('pagelline.index', ['classi' => $classi, 'pagelline' => Pagellina::with(['classe', 'periodo'])->whereIn('classe_id', $classi->pluck('id'))->orderByDesc('al')->orderBy('classe_id')->get()]);
    }

    private function valida(Request $request): array
    {
        return $request->validate(['titolo' => 'required|string|max:120', 'al' => 'required|date|before_or_equal:today', 'testo' => 'nullable|string|max:2000'],
            ['al.before_or_equal' => 'I voti si possono consegnare solo fino a oggi.']);
    }

    private function periodo(string $al): Periodo
    {
        return Periodo::per($al) ?? abort(422, 'La data non è in un periodo dell\'anno scolastico.');
    }

    public function store(Request $request)
    {
        $classi = $this->classi($request->user());
        $dati = $this->valida($request);
        $scelte = $request->validate(['classi' => 'required|array', 'classi.*' => 'integer'], ['classi.required' => 'Scegli almeno una classe.'])['classi'];
        $scelte = $classi->whereIn('id', array_map('intval', $scelte));
        $this->consenti($scelte->isNotEmpty());
        $periodo = $this->periodo($dati['al']);
        $nuove = $scelte->map(fn ($c) => Pagellina::create($dati + ['classe_id' => $c->id, 'periodo_id' => $periodo->id, 'autore_id' => $request->user()->id]));

        return $nuove->count() === 1 ? $this->fatto('Pagellina pronta: aggiungi le note e pubblicala.', 'pagelline.show', $nuove->first()) : $this->fatto("Pagelline preparate: {$nuove->count()}.");
    }

    public function show(Request $request, Pagellina $pagellina)
    {
        $this->accesso($request, $pagellina);

        return view('pagelline.show', ['p' => $pagellina, 'alunni' => $this->pagelline->alunni($pagellina), 'note' => $pagellina->studenti()->pluck('nota', 'alunno_id'),
            'letture' => $pagellina->pubblicata_il ? $this->letture->dellaPagellina($pagellina) : null]);
    }

    public function update(Request $request, Pagellina $pagellina)
    {
        $this->bozza($request, $pagellina);
        $dati = $this->valida($request);
        $note = $request->validate(['note' => 'nullable|array', 'note.*' => 'nullable|string|max:1000'])['note'] ?? [];
        $pagellina->update($dati + ['periodo_id' => $this->periodo($dati['al'])->id]);
        foreach ($this->pagelline->alunni($pagellina->fresh()) as $a) {
            if (array_key_exists($a->id, $note)) {
                $pagellina->studenti()->updateOrCreate(['alunno_id' => $a->id], ['nota' => $note[$a->id]]);
            }
        }
        if ($request->input('azione') === 'pubblica') {
            $this->pagelline->pubblica($pagellina->fresh());

            return $this->fatto('Pagellina pubblicata: genitori e studenti hanno ricevuto un avviso.');
        }

        return $this->fatto('Pagellina salvata.');
    }

    /** Pubblica insieme tutte le bozze: solo la dirigenza. */
    public function pubblicaTutte(Request $request)
    {
        $this->consenti($request->user()->dirigenza());
        $bozze = Pagellina::whereNull('pubblicata_il')->whereIn('classe_id', $this->classi($request->user())->pluck('id'))->get()->filter(fn ($p) => $this->pagelline->alunni($p)->isNotEmpty());
        $bozze->each(fn ($p) => $this->pagelline->pubblica($p));

        return $this->fatto("Pagelline pubblicate: {$bozze->count()}.");
    }

    public function ritira(Request $request, Pagellina $pagellina)
    {
        $this->accesso($request, $pagellina);
        $pagellina->update(['pubblicata_il' => null]);

        return $this->fatto('Pagellina ritirata: le famiglie non la vedono più. Se la ripubblichi dovranno confermarla di nuovo.');
    }

    public function destroy(Request $request, Pagellina $pagellina)
    {
        $this->bozza($request, $pagellina);
        abort_if(LetturaScrutinio::where(['tipo' => 'pagellina', 'documento_id' => $pagellina->id])->exists(), 422, 'Qualcuno l\'ha già letta: la pagellina non si può eliminare.');
        $pagellina->delete();

        return $this->fatto('Pagellina eliminata.', 'pagelline.index');
    }

    public function sollecita(Request $request, Pagellina $pagellina)
    {
        $this->accesso($request, $pagellina);
        abort_unless($pagellina->pubblicata_il, 422, 'La pagellina non è pubblicata.');

        return $this->fatto('Persone avvisate: '.$this->letture->sollecita($this->letture->dellaPagellina($pagellina), $pagellina->titolo).'.');
    }

    public function pdf(Request $request, Pagellina $pagellina)
    {
        $this->accesso($request, $pagellina);

        return $this->documento($pagellina, $this->pagelline->alunni($pagellina), $pagellina->classe->nome);
    }

    /** Il documento di uno studente: per la famiglia solo se pubblicato, e resta annotato che lo ha aperto. */
    public function studente(Request $request, Pagellina $pagellina, Alunno $alunno)
    {
        $u = $request->user();
        $this->consenti($u->famiglia() ? $pagellina->pubblicata_il !== null && $u->vedeAlunno($alunno) : $u->vedeVotiClasse($pagellina->classe));
        $alunni = $this->pagelline->alunni($pagellina)->where('id', $alunno->id)->values();
        abort_if($alunni->isEmpty(), 404);
        $this->letture->aperto($u, $alunno, 'pagellina', $pagellina->id);

        return $this->documento($pagellina, $alunni, $alunno->nominativo);
    }

    private function documento(Pagellina $p, Collection $alunni, string $nome)
    {
        abort_if($alunni->isEmpty(), 422, 'Nessuno studente nella classe.');

        return Pdf::loadView('pdf.prospetti.consegna', ['p' => $p->load(['classe.annoScolastico', 'periodo']), 'schede' => $this->pagelline->schede($p, $alunni)])->setPaper('a4')->download(Str::slug("pagellina $nome").'.pdf');
    }
}
