<?php

namespace App\Http\Controllers\Sito\Concerns;

use App\Models\LogAttivita;
use App\Models\Sito\Minisito;
use App\Services\EsportaSito;
use Illuminate\Http\Request;
use RuntimeException;

/** Invia la copia del sito della scuola o di un solo minisito e la segna nel registro delle attività. */
trait ScaricaEsportazione
{
    private function copia(Request $request, EsportaSito $esporta, string $formato, ?Minisito $m = null)
    {
        $tutto = $request->boolean('tutto');
        set_time_limit(0);
        $nome = ($m?->slug ?? 'sito').'-'.now()->format('Y-m-d');
        try {
            $r = $formato === 'zip'
                ? response()->download($esporta->zip($tutto, $m), "$nome.zip", ['Content-Type' => 'application/zip'])->deleteFileAfterSend()
                : response($esporta->wordpress($tutto, $m), 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"$nome-wordpress.xml\""]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['formato' => $e->getMessage()]);
        }
        $r->headers->set('Cache-Control', 'private, no-store');
        LogAttivita::scrivi('impostazioni', null, ['sezione' => $m ? 'Minisito '.$m->nome : 'Sito web', 'esportazione' => $formato, 'con bozze e riservati' => $tutto ? 'si' : 'no']);

        return $r;
    }
}
