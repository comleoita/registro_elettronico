<?php

namespace App\Http\Controllers;

use App\Models\Elezioni\Elettore;
use App\Models\Elezioni\Elezione;
use App\Services\Elezioni;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LogicException;

/**
 * La scheda. Un errore non rimanda mai indietro la scelta fatta: finirebbe nella sessione, insieme al nome di chi vota.
 */
class VotoElezioneController extends Controller
{
    public function __construct(private Elezioni $elezioni) {}

    private function apribile(Elettore $x): bool
    {
        $e = $x->collegio->elezione;
        $this->elezioni->apri($e);

        return ! $x->escluso && $e->fase() === 'voto' && $this->elezioni->siVota($x->collegio->fresh());
    }

    private function scheda(Elettore $x, string $azione)
    {
        $c = $x->collegio->load(['classe', 'elezione', 'liste' => fn ($q) => $q->where('stato', 'ammessa'), 'liste.candidati', 'candidati' => fn ($q) => $q->where('stato', 'ammessa')]);

        return response()->view('elezioni.scheda', ['c' => $c, 'e' => $c->elezione, 'azione' => $azione])->header('Cache-Control', 'no-store, private');
    }

    public function mostra(Request $request, Elettore $elettore)
    {
        $this->consenti($elettore->user_id === $request->user()->id && $elettore->collegio->elezione->online() && $this->apribile($elettore));

        return $elettore->ha_votato ? $this->fatto('Hai già votato.', 'elezioni.index') : $this->scheda($elettore, route('elezioni.vota.invia', $elettore));
    }

    public function vota(Request $request, Elettore $elettore)
    {
        $this->consenti($elettore->user_id === $request->user()->id && $elettore->collegio->elezione->online() && $this->apribile($elettore));
        $errore = $this->imbuca($request, $elettore);

        return $errore ? redirect()->route('elezioni.vota', $elettore)->withErrors($errore) : redirect()->route('elezioni.ricevuta', $elettore);
    }

    /** Null se il voto è nell'urna, altrimenti che cosa non va. */
    private function imbuca(Request $request, Elettore $x): ?string
    {
        try {
            return $this->elezioni->vota($x, $request->only(['lista', 'preferenze', 'bianca'])) ? null : 'Hai già votato.';
        } catch (InvalidArgumentException|LogicException $e) {
            return $e->getMessage();
        }
    }

    /** Conferma che il voto c'è, senza dire quale né quando. */
    public function ricevuta(Request $request, Elettore $elettore)
    {
        $this->consenti($elettore->user_id === $request->user()->id && $elettore->ha_votato);

        return view('elezioni.ricevuta', ['nome' => $elettore->nome, 'c' => $elettore->collegio, 'e' => $elettore->collegio->elezione, 'seggio' => false]);
    }

    // --- A scuola, con il codice consegnato dalla commissione

    public function seggio(Request $request)
    {
        $x = $this->daSessione($request);

        return $x ? $this->scheda($x, route('elezioni.seggio.vota')) : response()->view('elezioni.seggio', ['esempi' => $this->esempi()])->header('Cache-Control', 'no-store, private');
    }

    /** Codici inventati per il disegno del tagliando: uno per ogni tipo usato nelle elezioni aperte. @return list<string> */
    private function esempi(): array
    {
        $usati = Elezione::where('stato', 'indetta')->where('modo_voto', '!=', 'online')->where('apre', '<=', now())->where('chiude', '>', now())->get()->map(fn ($e) => $e->opzioniSeggio()['codice'])->all();
        $esempi = config('elezioni.codici_esempio');

        return array_values(array_intersect_key($esempi, array_flip($usati ?: ['voce'])));
    }

    private function daSessione(Request $request): ?Elettore
    {
        [$impronta, $scade] = $request->session()->get('elezioni.codice', [null, 0]);
        $x = $impronta && $scade > now()->timestamp ? Elettore::where('codice', $impronta)->where('ha_votato', false)->first() : null;

        return $x && $x->collegio->elezione->conSeggio() && $this->apribile($x) ? $x : null;
    }

    public function entra(Request $request)
    {
        $codice = $request->input('codice');
        $impronta = Elezioni::impronta(is_string($codice) ? $codice : '');
        $x = Elettore::conCodice($impronta)->first();
        if (! $x || ! $x->collegio->elezione->conSeggio() || ! $this->apribile($x)) {
            return redirect()->route('elezioni.seggio')->withErrors('Codice non valido o scaduto: chiedi alla commissione elettorale.');
        }
        $request->session()->put('elezioni.codice', [$impronta, now()->addMinutes(10)->timestamp]);

        return redirect()->route('elezioni.seggio');
    }

    public function votaAlSeggio(Request $request)
    {
        $x = $this->daSessione($request);
        if (! $x) {
            $request->session()->forget('elezioni.codice');

            return redirect()->route('elezioni.seggio')->withErrors('Il tempo è finito: inserisci di nuovo il codice.');
        }
        if ($errore = $this->imbuca($request, $x)) {
            return redirect()->route('elezioni.seggio')->withErrors($errore);
        }
        $request->session()->forget('elezioni.codice');

        return view('elezioni.ricevuta', ['nome' => $x->nome, 'c' => $x->collegio, 'e' => $x->collegio->elezione, 'seggio' => true]);
    }
}
