<?php

namespace App\Http\Controllers;

use App\Models\Disposizione;
use App\Models\Docente;
use App\Models\Impostazione;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Services\Disposizioni;
use App\Services\Orario\Problema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Ore a disposizione nell'orario dei docenti. */
class DisposizioneController extends Controller
{
    public function index(Request $request, Disposizioni $servizio)
    {
        $docenti = Docente::withCount('disposizioni')->where('attivo', true)->orderBy('cognome')->orderBy('nome')->get();
        $docente = $docenti->firstWhere('id', $request->integer('docente'));

        return view('orario.disposizioni', [
            'docenti' => $docenti, 'docente' => $docente, 'lezioni' => $servizio->lezioni(), 'proposte' => $servizio->proposte($docenti), 'ore' => OraLezione::orderBy('numero')->get(),
            'giorni' => array_intersect_key(config('registro.giorni'), array_flip(array_map('intval', Problema::regole()['giorni']))),
            'celle' => Disposizione::with('docente')->get()->sortBy('docente.nominativo')->groupBy(fn ($x) => "$x->giorno-$x->ora"),
            'impegni' => $docente ? OrarioLezione::correnti()->with('cattedra.classe')->whereRelation('cattedra', 'docente_id', $docente->id)->get()->groupBy(fn ($l) => "$l->giorno-$l->ora")->map(fn ($l) => $l->pluck('cattedra.classe.nome')->unique()->join(', ')) : collect(),
        ]);
    }

    /** Salva quante ore spettano a ciascuno e le colloca nella settimana. */
    public function salva(Request $request, Disposizioni $servizio)
    {
        $dati = $request->validate(['ore' => 'required|array', 'ore.*' => 'nullable|integer|between:0,30', 'ore_cattedra' => 'required|integer|between:1,36'], [], ['ore.*' => 'ore a disposizione']);
        Impostazione::scrivi('ore_cattedra', (string) $dati['ore_cattedra']);
        foreach (Docente::whereIn('id', array_keys($dati['ore']))->get() as $d) {
            $d->update(['ore_disposizione' => (int) $dati['ore'][$d->id]]);
        }

        return $this->esito($servizio);
    }

    /** Assegna a tutti le ore che mancano al completamento dell'orario di servizio. */
    public function proponi(Disposizioni $servizio)
    {
        $docenti = Docente::where('attivo', true)->get();
        $proposte = $servizio->proposte($docenti);
        foreach ($docenti as $d) {
            $d->update(['ore_disposizione' => $proposte[$d->id]]);
        }

        return $this->esito($servizio);
    }

    private function esito(Disposizioni $servizio)
    {
        $senza = $servizio->colloca();

        return $this->fatto('Ore a disposizione collocate: '.Disposizione::count().'.'.($senza ? ' Senza posto: '.implode(', ', $senza).'.' : ''), 'orario.disposizioni');
    }

    /** Collocazione scelta a mano per un docente. */
    public function docente(Request $request, Docente $docente)
    {
        $celle = $request->validate(['celle' => 'nullable|array|max:60', 'celle.*' => 'regex:/^[1-6]-\d{1,2}$/'])['celle'] ?? [];
        $ore = OraLezione::pluck('numero')->all();
        $occupate = OrarioLezione::correnti()->whereRelation('cattedra', 'docente_id', $docente->id)->get()->map(fn ($l) => "$l->giorno-$l->ora")->all();
        $scelte = array_filter(array_unique($celle), fn ($c) => ! in_array($c, $occupate, true) && in_array((int) explode('-', $c)[1], $ore));
        DB::transaction(function () use ($docente, $scelte) {
            $docente->disposizioni()->delete();
            foreach ($scelte as $c) {
                [$g, $o] = explode('-', $c);
                $docente->disposizioni()->create(['giorno' => $g, 'ora' => $o]);
            }
            $docente->update(['ore_disposizione' => count($scelte)]);
        });

        return $this->fatto("Ore a disposizione di {$docente->nominativo} salvate.", 'orario.disposizioni', ['docente' => $docente->id]);
    }
}
