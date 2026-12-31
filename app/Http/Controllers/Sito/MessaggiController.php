<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Models\Sito\Contatto;
use App\Models\Sito\MessaggioContatto;
use App\Services\MessaggiSito;
use Illuminate\Http\Request;

/** Messaggi arrivati dal sito, per chi li riceve. */
class MessaggiController extends Controller
{
    public function __construct(private MessaggiSito $messaggi) {}

    public function index(Request $request)
    {
        $moduli = Contatto::letti($request->user())->orderBy('titolo')->pluck('titolo', 'id');
        abort_if($moduli->isEmpty() && ! $request->user()->dirigente(), 403);
        $tutti = $request->query('vista') === 'tutti';
        $scelto = $moduli->has($request->integer('modulo')) ? $request->integer('modulo') : null;

        return view('sito.contatti.messaggi', [
            'moduli' => $moduli, 'scelto' => $scelto, 'tutti' => $tutti,
            'messaggi' => MessaggioContatto::with(['contatto', 'gestore'])->whereIn('contatto_id', $scelto ? [$scelto] : $moduli->keys())->when(! $tutti, fn ($q) => $q->whereNull('gestito_il'))->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    private function mio(Request $request, MessaggioContatto $m): MessaggioContatto
    {
        abort_unless($m->vede($request->user()), 403);

        return $m;
    }

    public function mostra(Request $request, MessaggioContatto $messaggio)
    {
        return view('sito.contatti.messaggio', ['m' => $this->mio($request, $messaggio)->load(['contatto', 'gestore'])]);
    }

    public function gestito(Request $request, MessaggioContatto $messaggio)
    {
        $si = $request->boolean('gestito');
        $this->messaggi->gestito($this->mio($request, $messaggio), $si ? $request->user() : null);

        return $this->fatto($si ? 'Messaggio segnato come gestito.' : 'Il messaggio è di nuovo da gestire.');
    }

    public function elimina(Request $request, MessaggioContatto $messaggio)
    {
        $this->messaggi->elimina($this->mio($request, $messaggio));

        return $this->fatto('Messaggio eliminato.', 'messaggi-sito.index');
    }
}
