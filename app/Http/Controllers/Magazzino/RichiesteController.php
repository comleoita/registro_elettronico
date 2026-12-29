<?php

namespace App\Http\Controllers\Magazzino;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Classe;
use App\Models\Magazzino\Articolo;
use App\Models\Magazzino\RichiestaMateriale;
use App\Models\Magazzino\RigaRichiesta;
use App\Services\Magazzino;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** Richieste di materiale: chi lavora a scuola chiede, chi gestisce il magazzino decide e consegna. */
class RichiesteController extends Controller
{
    public function __construct(private Magazzino $magazzino) {}

    public function index(Request $request)
    {
        $stato = $request->query('stato', '');

        return view('magazzino.richieste', ['richieste' => RichiestaMateriale::with('righe.articolo')
            ->when(isset(RichiestaMateriale::STATI[$stato]), fn ($q) => $q->where('stato', $stato))
            ->when(trim((string) $request->query('q')), fn ($q, $t) => $q->where(fn ($w) => $w->where('richiedente', 'like', "%$t%")->orWhere('destinazione', 'like', "%$t%")))
            ->latest('id')->paginate(30)->withQueryString()]);
    }

    public function nuova()
    {
        return view('magazzino.nuova', ['articoli' => Articolo::richiedibili()->orderBy('categoria')->orderBy('nome')->get(), 'classi' => Classe::correnti()->get()->pluck('nome', 'id'), 'aule' => self::aule()]);
    }

    public static function aule(?int $anche = null)
    {
        return Aula::where(fn ($q) => $q->where('attiva', true)->when($anche, fn ($w) => $w->orWhere('id', $anche)))->orderBy('nome')->pluck('nome', 'id');
    }

    public function store(Request $request)
    {
        $d = $request->validate(['quantita' => 'required|array|max:1000', 'quantita.*' => 'nullable|integer|between:0,1000', 'classe_id' => 'nullable|integer', 'aula_id' => 'nullable|integer', 'note' => 'nullable|string|max:500'],
            ['quantita.*.between' => 'La quantità va da 1 a 1000.', 'quantita.*.integer' => 'Scrivi le quantità come numeri interi.']);
        $quantita = array_map('intval', array_filter($d['quantita']));
        if (! $quantita) {
            throw ValidationException::withMessages(['quantita' => 'Scrivi la quantità di almeno un articolo.']);
        }
        if (Articolo::richiedibili()->whereIn('id', array_keys($quantita))->count() !== count($quantita)) {
            throw ValidationException::withMessages(['quantita' => 'Un articolo scelto non si può più chiedere: ricarica la pagina.']);
        }
        $classe = isset($d['classe_id']) ? Classe::correnti()->findOrFail($d['classe_id']) : null;
        $aula = isset($d['aula_id']) ? Aula::where('attiva', true)->findOrFail($d['aula_id']) : null;
        // Un doppio clic sul pulsante non deve creare due richieste.
        $u = $request->user();
        if (! Cache::add("magazzino-chiede-{$u->id}-".md5(json_encode([$quantita, $d['classe_id'] ?? null, $d['aula_id'] ?? null, $d['note'] ?? null])), 1, 10)) {
            return $this->fatto('Richiesta già inviata.', 'magazzino.mie');
        }
        $r = $this->magazzino->chiedi($u, $quantita, ['classe_id' => $classe?->id, 'aula_id' => $aula?->id, 'destinazione' => implode(', ', array_filter([$classe?->nome, $aula?->nome])) ?: null, 'note' => $d['note'] ?? null]);

        return $this->fatto('Richiesta inviata: riceverai un avviso quando il materiale è pronto.', 'magazzino.richieste.show', $r);
    }

    public function show(Request $request, RichiestaMateriale $richiesta)
    {
        $u = $request->user();
        $this->consenti($richiesta->visibileA($u));
        $gestisce = $u->gestisceMagazzino();
        $richiesta->load(['righe.articolo', 'decisore', 'consegnataDa']);

        return view('magazzino.richiesta', ['r' => $richiesta, 'gestisce' => $gestisce,
            // Già approvato per altri e non ancora ritirato: aiuta a decidere.
            'promessi' => $gestisce ? RigaRichiesta::whereIn('articolo_id', $richiesta->righe->pluck('articolo_id'))->where('richiesta_id', '!=', $richiesta->id)->whereRelation('richiesta', 'stato', 'approvata')->toBase()->selectRaw('articolo_id, sum(approvati) as n')->groupBy('articolo_id')->pluck('n', 'articolo_id') : collect()]);
    }

    public function annulla(Request $request, RichiestaMateriale $richiesta)
    {
        $this->consenti($richiesta->visibileA($request->user()) && $richiesta->autore_id === $request->user()->id);
        $this->magazzino->ritira($richiesta);

        return $this->fatto('Richiesta annullata.');
    }

    public function approva(Request $request, RichiestaMateriale $richiesta)
    {
        $d = $request->validate(['approvati' => 'required|array', 'approvati.*' => 'nullable|integer|between:0,1000', 'risposta' => 'nullable|string|max:500']);
        $this->magazzino->approva($richiesta, array_map('intval', $d['approvati']), $d['risposta'] ?? null, $request->user(), ! $request->boolean('consegna'));
        if ($request->boolean('consegna')) {
            try {
                return $this->consegna($request, $richiesta);
            } catch (ValidationException $e) {
                // Approvata ma non consegnata, per esempio perché la giacenza non basta: chi l'ha fatta deve saperlo.
                $this->magazzino->avvisaPronto($richiesta->refresh());
                throw $e;
            }
        }

        return $this->fatto('Richiesta approvata: chi l\'ha fatta riceve un avviso.');
    }

    public function respingi(Request $request, RichiestaMateriale $richiesta)
    {
        $this->magazzino->respingi($richiesta, $request->validate(['risposta' => 'required|string|max:500'], ['risposta.required' => 'Scrivi il motivo.'])['risposta'], $request->user());

        return $this->fatto('Richiesta non approvata: chi l\'ha fatta riceve un avviso con il motivo.');
    }

    public function consegna(Request $request, RichiestaMateriale $richiesta)
    {
        $this->magazzino->consegna($richiesta, $request->user());

        return $this->fatto('Consegna registrata: le giacenze sono aggiornate.');
    }

    public function annullaConsegna(Request $request, RichiestaMateriale $richiesta)
    {
        $this->magazzino->annullaConsegna($richiesta, $request->validate(['motivo' => 'required|string|max:200'], ['motivo.required' => 'Scrivi perché la annulli.'])['motivo'], $request->user());

        return $this->fatto('Consegna annullata: il materiale è tornato in giacenza e la richiesta è di nuovo da consegnare.');
    }
}
