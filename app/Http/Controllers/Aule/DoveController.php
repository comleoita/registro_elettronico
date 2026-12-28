<?php

namespace App\Http\Controllers\Aule;

use App\Http\Controllers\Controller;
use App\Models\Aula;
use App\Models\Sito\Contenuto;
use App\Services\Aule\DoveSiTrova;
use App\Services\Sito;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Ricerca delle aule, per chi ha accesso al registro e per gli esterni. */
class DoveController extends Controller
{
    public function __construct(private DoveSiTrova $dove) {}

    public function index(Request $request, Sito $sito)
    {
        if (! $request->user()) {
            if (! $this->dove->pubblico()) {
                return redirect()->guest(route('login'));
            }
            if ($sito->attivo()) {
                return redirect()->route('sito.dove', $request->only(['q', 'aula', 'piano']));
            }
        }

        return view('aule.dove', $this->dati($request, $request->user()) + ['rotta' => 'aule.dove']);
    }

    /** La pagina del sito mostra a tutti la stessa cosa, anche a chi ha fatto l'accesso. */
    public function sito(Request $request)
    {
        abort_unless($this->dove->pubblico(), 404);

        return view('aule.dove-sito', $this->dati($request, null) + ['rotta' => 'sito.dove']);
    }

    private function dati(Request $request, $u): array
    {
        $q = mb_substr(trim((string) $request->string('q')), 0, 60);
        $aule = $this->dove->aule($u, $q);
        $scelta = $request->filled('aula') ? $this->dove->aule($u)->firstWhere('id', $request->integer('aula')) ?? abort(404) : ($q !== '' && $aule->count() === 1 ? $aule->first() : null);
        $piani = $this->dove->piani($u);
        $piano = $scelta ? ($scelta->spazio ? $piani->firstWhere('id', $scelta->spazio->piano_id) : null) : ($piani->firstWhere('id', $request->integer('piano')) ?? $piani->first(fn ($p) => $p->livello === 0) ?? $piani->first());

        return ['q' => $q, 'aule' => $aule, 'a' => $scelta, 'piani' => $piani, 'piano' => $piano, 'spazi' => $piano ? $this->dove->spazi($piano, $u) : collect(), 'dove' => $this->dove, 'chi' => $u,
            'indicazioni' => $scelta ? $this->dove->indicazioni($scelta, $u) : [], 'eventi' => $scelta ? $this->dove->eventi($scelta) : collect()];
    }

    // --- Che cosa vedono gli esterni

    public function esterni()
    {
        return view('aule.esterni', ['aule' => Aula::where('attiva', true)->with('spazio')->get()->sort(fn ($a, $b) => strnatcasecmp($a->nome, $b->nome)), 'luoghi' => modulo('sito') ? Contenuto::where('tipo', 'luogo')->orderBy('titolo')->pluck('titolo', 'id') : collect(), 'mostra' => app(Sito::class)->mostra('aule')]);
    }

    public function salvaEsterni(Request $request, Sito $sito)
    {
        $d = $request->validate(['mostra' => 'nullable|boolean', 'pubblica' => 'nullable|array', 'luogo' => 'nullable|array', 'luogo.*' => ['nullable', Rule::exists('sito_contenuti', 'id')->where('tipo', 'luogo')]]);
        $sito->imposta('aule', $request->boolean('mostra'));
        foreach (Aula::where('attiva', true)->get() as $a) {
            $a->update(['pubblica' => isset($d['pubblica'][$a->id])] + (modulo('sito') ? ['luogo_id' => $d['luogo'][$a->id] ?? null] : []));
        }

        return $this->fatto('Scelte salvate.');
    }
}
