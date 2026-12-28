<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Models\LogAttivita;
use App\Services\EsportaSito;
use App\Services\Sito;
use Illuminate\Http\Request;
use RuntimeException;

/** Copia del sito da scaricare e indirizzi che altri programmi possono leggere. */
class EsportaController extends Controller
{
    public function index(EsportaSito $esporta, Sito $sito)
    {
        return view('sito.gestione.esporta', ['conteggi' => $esporta->conteggi(), 'attivo' => $sito->attivo()]);
    }

    public function scarica(Request $request, EsportaSito $esporta, string $formato)
    {
        $tutto = $request->boolean('tutto');
        set_time_limit(0);
        $nome = 'sito-'.now()->format('Y-m-d');
        try {
            $r = $formato === 'zip'
                ? response()->download($esporta->zip($tutto), "$nome.zip", ['Content-Type' => 'application/zip'])->deleteFileAfterSend()
                : response($esporta->wordpress($tutto), 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"$nome-wordpress.xml\""]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['formato' => $e->getMessage()]);
        }
        $r->headers->set('Cache-Control', 'private, no-store');
        LogAttivita::scrivi('impostazioni', null, ['sezione' => 'Sito web', 'esportazione' => $formato, 'con bozze e riservati' => $tutto ? 'si' : 'no']);

        return $r;
    }
}
