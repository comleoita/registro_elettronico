<?php

namespace App\Http\Controllers\Magazzino;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Magazzino\Affidamento;
use App\Models\Magazzino\Bene;
use App\Models\Protocollo\Regola;
use App\Services\CopieProtocollate;
use App\Services\Magazzino;
use App\Services\Protocollo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Beni affidati alle persone: consegna con verbale, restituzione, storico. */
class AffidamentiController extends Controller
{
    private const TIPO = 'verbale_affidamento';

    private const RICONSEGNA = 'verbale_riconsegna';

    public function __construct(private Magazzino $magazzino, private Protocollo $protocollo) {}

    public function index(Request $request)
    {
        $mostra = $request->query('mostra', 'aperti');
        $elenco = Affidamento::with(['righe', 'protocolli'])
            ->when($mostra === 'aperti', fn ($q) => $q->aperti())->when($mostra === 'conclusi', fn ($q) => $q->whereDoesntHave('righe', fn ($r) => $r->whereNotNull('aperto_id')))->when($mostra === 'cessati', fn ($q) => $q->aperti()->senzaServizio())
            ->when(trim((string) $request->query('q')), fn ($q, $t) => $q->where(fn ($w) => $w->where('persona', 'like', "%$t%")->orWhere('luogo', 'like', "%$t%")->orWhereHas('righe', fn ($r) => $r->where('descrizione', 'like', "%$t%"))))
            ->latest('dal')->latest('id')->paginate(30)->withQueryString();
        $elenco->getCollection()->each->soloProtocolliDiConsegna();

        return view('magazzino.affidamenti', ['affidamenti' => $elenco, 'mostra' => $mostra, 'cessati' => Affidamento::whereIn('id', $elenco->pluck('id'))->senzaServizio()->pluck('id')]);
    }

    public function nuovo(Request $request)
    {
        $ids = array_filter(array_map('intval', (array) ($request->old('beni') ?? $request->query('beni', []))));
        $beni = Bene::with(['aula', 'aperto.affidamento'])->whereIn('id', $ids)->orderBy('numero')->get();
        [$fuori, $liberi] = $beni->partition(fn ($b) => $b->aperto || $b->dismesso_il);
        if ($liberi->isEmpty()) {
            return redirect()->route('magazzino.beni.index', ['mostra' => 'liberi'])->withErrors($fuori->isEmpty() ? 'Spunta i beni da affidare, poi scegli "Affida".' : 'I beni scelti sono già affidati oppure dismessi.');
        }

        return view('magazzino.affida', ['beni' => $liberi, 'fuori' => $fuori, 'persone' => $this->magazzino->personale(), 'aule' => RichiesteController::aule(), 'protocolla' => modulo('protocollo') ? Regola::per(self::TIPO)->modo === 'automatico' : null]);
    }

    public function store(Request $request)
    {
        $persone = $this->magazzino->personale()->keyBy('id');
        $d = $request->validate(['beni' => 'required|array|max:200', 'beni.*' => 'integer|distinct', 'user_id' => ['required', Rule::in($persone->keys())], 'aula_id' => ['nullable', Rule::exists(Aula::class, 'id')], 'dal' => 'required|date|before_or_equal:today', 'note' => 'nullable|string|max:500'],
            ['beni.required' => 'Scegli almeno un bene.', 'user_id.required' => 'Scegli la persona.', 'user_id.in' => 'Questa persona non è in servizio.', 'dal.before_or_equal' => 'La data non può essere futura.']);
        $beni = Bene::whereIn('id', $d['beni'])->get();
        abort_unless($beni->count() === count($d['beni']), 404);
        $aula = isset($d['aula_id']) ? Aula::find($d['aula_id']) : null;
        $a = $this->magazzino->affida($beni, $persone[$d['user_id']], ['aula_id' => $aula?->id, 'luogo' => $aula?->nome, 'dal' => $d['dal'], 'note' => $d['note'] ?? null], $request->user());

        return $this->fatto('Affidamento registrato: scarica il verbale di consegna da far firmare.'.($request->boolean('protocolla') ? $this->numera($a) : ''), 'magazzino.affidamenti.show', $a);
    }

    private function numera(Affidamento $a): string
    {
        if (! modulo('protocollo')) {
            return '';
        }

        return $this->protocollo->evento(self::TIPO, $a, '', false, 'automatico') ? ' Verbale protocollato.' : ' Il protocollo non è riuscito: lo trovi tra i documenti da protocollare.';
    }

    /** Protocollo deciso in un secondo momento. */
    public function protocolla(Affidamento $affidamento)
    {
        abort_unless(modulo('protocollo'), 404);

        return $this->fatto(trim($this->numera($affidamento)));
    }

    public function show(Request $request, Affidamento $affidamento)
    {
        $u = $request->user();
        $this->consenti($affidamento->visibileA($u));
        $affidamento->load(['righe.bene.aula', 'protocolli'])->soloProtocolliDiConsegna();

        return view('magazzino.affidamento', ['a' => $affidamento, 'gestisce' => $u->gestisceMagazzino(), 'aperte' => $affidamento->righe->whereNotNull('aperto_id'), 'aule' => RichiesteController::aule($affidamento->aula_id), 'cessato' => Affidamento::whereKey($affidamento->id)->senzaServizio()->exists()]);
    }

    public function verbale(Request $request, Affidamento $affidamento, CopieProtocollate $copie)
    {
        $this->consenti($affidamento->visibileA($request->user()));
        $nome = "verbale-consegna-{$affidamento->id}.pdf";
        // Con il timbro solo se è protocollato; scaricarlo non lo protocolla.
        $file = $copie->file($this->protocollo->trova(self::TIPO, $affidamento));

        return $file !== null ? CopieProtocollate::risposta($file, $nome) : Pdf::loadView('pdf.magazzino.verbale', ['a' => $affidamento->load('righe')])->setPaper('a4')->download($nome);
    }

    public function restituisci(Request $request, Affidamento $affidamento)
    {
        $d = $request->validate(['righe' => 'required|array', 'righe.*' => 'integer', 'restituito_il' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$affidamento->dal->format('Y-m-d')], 'stato' => ['required', Rule::in(array_keys(Bene::STATI))], 'note' => 'nullable|string|max:300', 'aula_id' => ['nullable', Rule::exists(Aula::class, 'id')], 'posto' => 'nullable|string|max:100'],
            ['righe.required' => 'Spunta almeno un bene.', 'restituito_il.after_or_equal' => 'La restituzione non può essere prima della consegna.', 'restituito_il.before_or_equal' => 'La data non può essere futura.']);
        $n = $this->magazzino->restituisci($affidamento, array_map('intval', $d['righe']), $d, $request->user());
        $protocollo = '';
        if (modulo('protocollo')) {
            $numero = (int) $affidamento->righe()->max('riconsegna');
            $protocollo = $this->protocollo->evento(self::RICONSEGNA, $affidamento->fresh(), "riconsegna:$numero") ? ' Verbale protocollato.' : ' Il verbale non è protocollato: lo trovi tra i documenti da protocollare.';
        }

        return $this->fatto(($n === 1 ? 'Restituzione registrata.' : "Restituzione registrata per $n beni.").' Scarica il verbale di riconsegna da far firmare.'.$protocollo);
    }

    /** Un verbale per ogni riconsegna; lo scarica anche chi ha riconsegnato. */
    public function riconsegna(Request $request, Affidamento $affidamento, int $numero, CopieProtocollate $copie)
    {
        $this->consenti($affidamento->visibileA($request->user()));
        $righe = $affidamento->righe()->where('riconsegna', $numero)->orderBy('id')->get();
        abort_if($righe->isEmpty(), 404);
        $nome = "verbale-riconsegna-{$affidamento->id}-$numero.pdf";
        $file = $copie->file($this->protocollo->trova(self::RICONSEGNA, $affidamento, "riconsegna:$numero"));

        return $file !== null ? CopieProtocollate::risposta($file, $nome) : Pdf::loadView('pdf.magazzino.riconsegna', ['a' => $affidamento, 'numero' => $numero, 'righe' => $righe])->setPaper('a4')->download($nome);
    }
}
