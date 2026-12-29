<?php

namespace App\Http\Controllers\Sidi;

use App\Http\Controllers\Controller;
use App\Models\LogAttivita;
use App\Models\Sidi\Invio;
use App\Services\EsportaTabella;
use App\Services\Sidi\Codici;
use App\Services\Sidi\Flusso;
use App\Services\Sidi\Pacchetto;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class FlussiController extends Controller
{
    public function mostra(Request $request, string $flusso, Codici $codici)
    {
        [$f, $scuole, $scuola, $ammesse, $scelte] = $this->leggi($request, $flusso, $codici);

        return view('sidi.flusso', ['codice' => $flusso, 'f' => $f->prepara($scuola, $scelte), 'scuole' => $scuole->keys(), 'scuola' => $scuola, 'ammesse' => $ammesse, 'scelte' => $scelte]);
    }

    public function scarica(Request $request, string $flusso, Codici $codici, EsportaTabella $esporta)
    {
        [$f, , $scuola, , $scelte] = $this->leggi($request, $flusso, $codici);
        $f->prepara($scuola, $scelte);
        if ($request->filled('righe')) {
            $nome = $request->string('righe')->toString();
            abort_unless(isset($f->strutture[$nome]), 404);
            LogAttivita::scrivi('esportazione', null, ['tipo' => "SIDI, righe di $nome", 'scuola' => $scuola]);

            return $esporta->risposta('xlsx', 'SIDI '.$f::nome().' '.$nome, $f->strutture[$nome]['colonne'], $f->strutture[$nome]['righe']);
        }
        if ($f->blocchi) {
            return back()->withErrors('Il file non è pronto: '.implode('; ', array_keys($f->blocchi)).'.');
        }
        $anno = $scelte->first()->annoScolastico;
        $p = Pacchetto::crea($f, $scuola, $anno->inizio->format('Y'));
        Invio::create(['anno_scolastico_id' => $anno->id, 'flusso' => $flusso, 'scuola' => $scuola, 'file' => $p['nome'], 'impronta' => hash('sha256', $p['dati']), 'alunni' => $f->alunni, 'esclusi' => count($f->esclusi), 'user_id' => $request->user()->id]);

        return response($p['dati'], 200, ['Content-Type' => 'application/zip', 'Content-Disposition' => 'attachment; filename="'.$p['nome'].'"']);
    }

    /** @return array{0: Flusso, 1: Collection, 2: string, 3: Collection, 4: Collection} */
    private function leggi(Request $request, string $flusso, Codici $codici): array
    {
        $f = Flusso::crea($flusso);
        abort_unless(Flusso::attivo($flusso), 404);
        $request->validate(['scuola' => 'nullable|string|max:10', 'classi' => 'nullable|array', 'classi.*' => 'integer', 'scelta' => 'nullable|boolean']);
        $scuole = $codici->scuole()->filter(fn ($c) => $f->ammesse($c)->isNotEmpty());
        $scuola = $scuole->has((string) $request->input('scuola')) ? (string) $request->input('scuola') : (string) $scuole->keys()->first();
        $ammesse = $f->ammesse($scuole[$scuola] ?? collect());
        $scelte = $request->has('scelta') ? $ammesse->whereIn('id', $request->input('classi', []))->values() : ($f::proponeTutte() ? $ammesse : collect());

        return [$f, $scuole, $scuola, $ammesse, $scelte];
    }
}
