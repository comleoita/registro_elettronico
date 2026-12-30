<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Models\Protocollo\Busta;
use App\Models\Protocollo\Registrazione;
use App\Services\Protocollo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gare con offerte in busta chiusa. */
class GaraController extends Controller
{
    public function index(Request $request)
    {
        return view('protocollo.gare', ['gare' => Busta::with(['registrazione.soggetti', 'registrazione.assegnazioni', 'registrazione.origine'])->orderBy('id')->get()->groupBy('gara')->sortByDesc(fn ($b) => $b->max('scade_il')), 'apre' => $request->user()->gestione()]);
    }

    /** Chiude in busta un documento già registrato, se nessuno lo ha ancora assegnato o pubblicato. */
    public function store(Request $request, Registrazione $registrazione, Protocollo $protocollo)
    {
        $this->consenti($registrazione->vede($request->user()));
        abort_if($registrazione->annullata_il || $registrazione->verso !== 'entrata' || $registrazione->busta || $registrazione->pubblicazioni()->exists(), 422, 'Questo protocollo non si può segnare come busta di gara.');
        $d = $request->validate(['gara' => 'required|string|min:3|max:200', 'scade_il' => 'required|date'], [], ['scade_il' => 'termine delle offerte']);
        DB::transaction(function () use ($registrazione, $protocollo, $d) {
            $registrazione->busta()->create($d);
            $protocollo->annota($registrazione, 'busta di gara chiusa', null, $d['gara']);
        });

        return $this->fatto('Busta chiusa: i file non si aprono fino all\'apertura delle offerte.');
    }

    /** Tutte le buste di una gara si aprono insieme, dopo il termine. */
    public function apri(Request $request, Protocollo $protocollo)
    {
        $this->consenti($request->user()->gestione());
        $d = $request->validate(['gara' => 'required|string|max:200', 'presenti' => 'required|string|min:3|max:500'], [], ['presenti' => 'persone presenti']);
        $buste = Busta::with('registrazione')->where('gara', $d['gara'])->whereNull('aperta_il')->get();
        abort_if($buste->isEmpty(), 422, 'Le buste di questa gara sono già aperte.');
        if ($buste->contains(fn ($b) => $b->scade_il > now())) {
            throw ValidationException::withMessages(['gara' => 'Il termine per presentare le offerte non è ancora scaduto: le buste restano chiuse.']);
        }
        $n = 0;
        DB::transaction(function () use ($buste, $protocollo, $request, $d, &$n) {
            foreach ($buste as $b) {
                if ($b->registrazione->annullata_il) {
                    continue;
                }
                $b->update(['aperta_il' => now(), 'aperta_da' => $request->user()->id, 'presenti' => $d['presenti']]);
                $protocollo->annota($b->registrazione, 'busta di gara aperta', null, 'Presenti: '.$d['presenti']);
                $n++;
            }
        });

        return $this->fatto($n === 1 ? 'Una busta aperta: data, ora e presenti restano nella storia.' : "$n buste aperte: data, ora e presenti restano nella storia.");
    }
}
