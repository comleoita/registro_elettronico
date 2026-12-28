<?php

namespace App\Http\Controllers\Aule;

use App\Http\Controllers\Controller;
use App\Models\Aule\Piano;
use App\Models\Classe;
use App\Services\Aule\Ambienti;
use App\Services\Aule\Geometria;
use App\Services\Aule\Pianta;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Fogli da appendere a inizio anno: piante con le classi ed elenco classe-aula. */
class StampeController extends Controller
{
    /** Spazio utile di un foglio in millimetri, tolti margini, titolo e note. */
    private const FOGLI = ['a4' => [297, 210], 'a3' => [420, 297]];

    private function piani()
    {
        return Piano::has('spazi')->with(['edificio', 'spazi.aula.classi' => fn ($q) => $q->correnti()])->get()->sortBy([fn ($a, $b) => strnatcasecmp($a->edificio->nome, $b->edificio->nome), ['livello', 'asc']])->values();
    }

    public function index()
    {
        return view('aule.stampe', ['piani' => $this->piani(), 'classi' => Classe::correnti()->count(), 'senza' => ($senza = Classe::correnti()->whereNull('aula_id')->get())->except((new Ambienti)->senzaAulaFissa($senza))->pluck('nome')]);
    }

    private function formato(Request $request): string
    {
        return $request->validate(['formato' => ['nullable', Rule::in(array_keys(self::FOGLI))], 'piani' => 'nullable|array', 'piani.*' => 'integer'])['formato'] ?? 'a4';
    }

    public function piante(Request $request, Pianta $pianta)
    {
        $formato = $this->formato($request);
        $piani = $this->piani()->when($request->filled('piani'), fn ($c) => $c->whereIn('id', $request->input('piani')));
        abort_if($piani->isEmpty(), 404);
        // Tutti i fogli hanno lo stesso verso: quello che rende più grande il piano più grande.
        [$lungo, $corto] = self::FOGLI[$formato];
        [, , $w, $h] = Geometria::riquadro($piani->first()->spazi->pluck('punti')->all());
        $steso = $w >= $h;
        [$larghezza, $altezza] = $steso ? [$lungo - 28, $corto - 62] : [$corto - 28, $lungo - 62];
        $materie = (new Ambienti)->materie();
        $pagine = $piani->map(function (Piano $p) use ($pianta, $larghezza, $altezza, $materie) {
            [, , $w, $h] = Geometria::riquadro($p->spazi->pluck('punti')->all(), 1);
            $k = min($larghezza / $w, $altezza / $h);
            $svg = $pianta->svg($p->spazi, function ($s) use ($materie) {
                if ($s->tipo === 'perimetro' || $s->tipo === 'corridoio') {
                    return null;
                }

                return $s->aula ? [...$s->aula->classi->pluck('nome'), $s->aula->nome, mb_strimwidth($materie[$s->aula_id] ?? '', 0, 40, '…')] : [$s->etichetta];
            }, ['scala' => $k * 96 / 25.4]);

            return ['piano' => $p, 'immagine' => 'data:image/svg+xml;base64,'.base64_encode($svg), 'w' => round($w * $k, 1), 'h' => round($h * $k, 1)];
        });

        return Pdf::loadView('pdf.aule.piante', ['pagine' => $pagine])->setPaper($formato, $steso ? 'landscape' : 'portrait')->download("planimetrie-$formato.pdf");
    }

    public function elenco(Request $request)
    {
        $formato = $this->formato($request);
        $classi = Classe::correnti()->with(['aula.spazio.piano.edificio', 'plesso', 'indirizzoStudio', 'gruppi.indirizzoStudio'])->get();
        abort_if($classi->isEmpty(), 404);

        return Pdf::loadView('pdf.aule.elenco', ['classi' => $classi, 'itineranti' => (new Ambienti)->senzaAulaFissa($classi), 'grande' => $formato === 'a3', 'conPiano' => $classi->contains(fn ($c) => $c->aula?->spazio)])->setPaper($formato)->download("classi-e-aule-$formato.pdf");
    }
}
