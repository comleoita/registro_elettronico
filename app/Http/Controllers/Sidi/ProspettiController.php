<?php

namespace App\Http\Controllers\Sidi;

use App\Http\Controllers\Controller;
use App\Models\Classe;
use App\Models\LogAttivita;
use App\Services\EsportaTabella;
use App\Services\Sidi\Prospetti;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ProspettiController extends Controller
{
    public function index(Request $request, Prospetti $prospetti)
    {
        $tutti = Prospetti::disponibili();
        $quale = isset($tutti[$request->query('quale')]) ? $request->query('quale') : array_key_first($tutti);
        $classi = $this->classi();
        $scelte = $this->scelte($request, $quale, $classi);
        $mese = $this->mese($request);

        return view('sidi.prospetti', ['tutti' => $tutti, 'quale' => $quale, 'classi' => $classi, 'scelte' => $scelte, 'mese' => $mese, 'tabella' => $scelte->isEmpty() ? null : $prospetti->crea($quale, $scelte, $mese)]);
    }

    public function scarica(Request $request, string $prospetto, string $formato, Prospetti $prospetti, EsportaTabella $esporta)
    {
        abort_unless(isset(Prospetti::disponibili()[$prospetto]), 404);
        $scelte = $this->scelte($request, $prospetto, $this->classi());
        abort_if($scelte->isEmpty(), 404);
        [$titolo, $colonne, $righe] = $prospetti->crea($prospetto, $scelte, $this->mese($request));
        LogAttivita::scrivi('esportazione', null, ['tipo' => $titolo, 'formato' => $formato]);

        return $esporta->risposta($formato, $titolo, $colonne, $righe);
    }

    private function classi(): Collection
    {
        return Classe::correnti()->with(['indirizzoStudio', 'annoScolastico'])->orderBy('anno')->orderBy('sezione')->get();
    }

    private function scelte(Request $request, string $quale, Collection $classi): Collection
    {
        $una = $classi->where('id', (int) $request->query('classe'))->values();

        return $una->isEmpty() && ! Prospetti::TUTTI[$quale][3] ? $classi : $una;
    }

    /** Primo giorno del mese scelto; senza scelta, il mese scorso, che è quello da comunicare. */
    private function mese(Request $request): Carbon
    {
        $m = (string) $request->query('mese');

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) ? Carbon::parse("$m-01") : today()->startOfMonth()->subMonthNoOverflow();
    }
}
