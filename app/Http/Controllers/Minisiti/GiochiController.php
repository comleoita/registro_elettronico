<?php

namespace App\Http\Controllers\Minisiti;

use App\Models\Sito\Minisito;
use App\Models\Sito\MinisitoGioco;
use App\Services\Giornalino\Compositore;
use App\Services\Giornalino\Gioco;
use App\Services\Giornalino\Modelli;
use App\Services\Giornalino\Stampa;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Giochi del minisito: chi redige li prepara, li mette in linea chi può pubblicare. */
class GiochiController extends BaseController
{
    private function entra(Request $request, Minisito $m, ?MinisitoGioco $g = null): void
    {
        $this->redige($request, $m);
        abort_unless($g === null || $g->minisito_id === $m->id, 404);
        $g?->setRelation('minisito', $m);
    }

    /** Un gioco pubblicato lo cambia solo chi può pubblicare. */
    private function modifica(Request $request, Minisito $m, MinisitoGioco $g): void
    {
        $this->entra($request, $m, $g);
        $this->consenti($g->stato === 'bozza' || $m->pubblica($request->user()));
    }

    public function index(Request $request, Minisito $minisito)
    {
        $this->entra($request, $minisito);

        return view('minisiti.gestione.giochi', ['m' => $minisito, 'giochi' => $minisito->giochi()->with('redattore')->latest('updated_at')->get()->each->setRelation('minisito', $minisito), 'pubblica' => $minisito->pubblica($request->user())]);
    }

    public function crea(Request $request, Minisito $minisito)
    {
        $this->entra($request, $minisito);
        $d = $request->validate(['titolo' => 'required|string|max:150', 'tipo' => ['required', Rule::in(array_keys(Gioco::TIPI))]]);
        $dati = Gioco::pulisci($d['tipo'], [], $minisito);
        if (in_array($d['tipo'], ['sudoku', 'crucinumero'], true)) {
            $dati['schema'] = Gioco::genera($d['tipo'], $dati)['schema'];
        }
        $g = $minisito->giochi()->create($d + ['dati' => $dati, 'user_id' => $request->user()->id]);

        return redirect()->route('gestione-minisiti.giochi.apri', [$minisito, $g]);
    }

    public function apri(Request $request, Minisito $minisito, MinisitoGioco $gioco)
    {
        $this->modifica($request, $minisito, $gioco);

        return view('minisiti.gestione.gioco', ['m' => $minisito, 'g' => $gioco, 'gioco' => ['istruzioni' => $gioco->istruzioni] + $gioco->perGiocare() + ['versione' => $gioco->versione, 'copertina_id' => $gioco->copertina_id, 'predefinite' => Gioco::TIPI[$gioco->tipo]['istruzioni'], 'manca' => Gioco::manca($gioco->tipo, $gioco->dati)], 'pubblica' => $minisito->pubblica($request->user())]);
    }

    /** Salvataggio automatico. */
    public function salva(Request $request, Minisito $minisito, MinisitoGioco $gioco)
    {
        $this->modifica($request, $minisito, $gioco);
        abort_if(strlen($request->getContent()) > 500_000, 413, 'Il gioco è troppo grande.');
        $d = $request->validate(['titolo' => 'required|string|max:150', 'istruzioni' => 'nullable|string|max:500', 'copertina_id' => ['nullable', 'integer', Rule::in($minisito->file()->immagini()->pluck('id'))], 'versione' => 'required|integer', 'dati' => 'required|array']);
        $dati = Gioco::pulisci($gioco->tipo, $d['dati'], $minisito);
        $manca = Gioco::manca($gioco->tipo, $dati);
        // Un gioco in linea resta giocabile: una modifica a metà non si salva.
        abort_if($manca && $gioco->stato === 'pubblicato', 422, $manca.' Il gioco è pubblicato: i lettori vedono ancora la versione precedente.');
        $gioco->fill(['titolo' => $d['titolo'], 'istruzioni' => $d['istruzioni'] ?? null, 'copertina_id' => $d['copertina_id'] ?? null, 'dati' => $dati]);
        $fatto = MinisitoGioco::whereKey($gioco->id)->where('versione', $d['versione'])->update(array_intersect_key($gioco->getAttributes(), array_flip(['titolo', 'istruzioni', 'copertina_id', 'dati'])) + ['versione' => $d['versione'] + 1]);
        abort_unless((bool) $fatto, 409, 'Nel frattempo qualcun altro ha modificato questo gioco.');

        return ['versione' => $d['versione'] + 1, 'manca' => $manca];
    }

    public function genera(Request $request, Minisito $minisito)
    {
        $this->entra($request, $minisito);
        $d = $request->validate(['tipo' => 'required|in:cruciverba,parole,sudoku,alveare,crucinumero']);

        return Gioco::genera($d['tipo'], Gioco::pulisci($d['tipo'], $request->all(), $minisito));
    }

    /** Il gioco da stampare e distribuire in classe, con le soluzioni in una pagina a parte. */
    public function pdf(Request $request, Minisito $minisito, MinisitoGioco $gioco)
    {
        $this->entra($request, $minisito, $gioco);
        abort_if(($manca = Gioco::manca($gioco->tipo, $gioco->dati)) !== null, 422, (string) $manca);
        $doc = (new Modelli($minisito))->foglioGioco($gioco);

        return response((new Stampa($doc, new Compositore($doc, $minisito, ['titolo' => $gioco->titolo])))->pdf($gioco->titolo, $minisito->nome), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.(Str::slug($gioco->titolo) ?: 'gioco').'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function stato(Request $request, Minisito $minisito, MinisitoGioco $gioco)
    {
        $this->entra($request, $minisito, $gioco);
        $this->consenti($minisito->pubblica($request->user()));
        $d = $request->validate(['stato' => 'required|in:bozza,pubblicato', 'dal' => 'nullable|date']);
        if ($d['stato'] === 'bozza') {
            $gioco->update(['stato' => 'bozza']);

            return $this->fatto('Gioco tolto dalla linea.');
        }
        if ($manca = Gioco::manca($gioco->tipo, $gioco->dati)) {
            return back()->withErrors(['gioco' => $manca]);
        }
        $gioco->update(['stato' => 'pubblicato', 'pubblicato_il' => $d['dal'] ?? now()]);

        return $this->fatto(! $gioco->inLinea() ? 'Il gioco uscirà il '.$gioco->pubblicato_il->format('d/m/Y \a\l\l\e H:i').'.' : ($minisito->visibile() ? 'Gioco pubblicato: i lettori lo trovano in "Giochi".' : 'Gioco pronto: si vedrà quando il minisito sarà in linea.'));
    }

    public function duplica(Request $request, Minisito $minisito, MinisitoGioco $gioco)
    {
        $this->entra($request, $minisito, $gioco);
        $n = $minisito->giochi()->create(['titolo' => mb_substr($gioco->titolo, 0, 140).' (copia)', 'user_id' => $request->user()->id] + $gioco->only(['tipo', 'istruzioni', 'dati', 'copertina_id']));

        return $this->fatto('Copia creata.', 'gestione-minisiti.giochi.apri', [$minisito, $n]);
    }

    public function elimina(Request $request, Minisito $minisito, MinisitoGioco $gioco)
    {
        $this->entra($request, $minisito, $gioco);
        $this->consenti($minisito->pubblica($request->user()) || ($gioco->stato === 'bozza' && $gioco->user_id === $request->user()->id));
        $gioco->delete();

        return $this->fatto('Gioco eliminato.', 'gestione-minisiti.giochi', $minisito);
    }
}
