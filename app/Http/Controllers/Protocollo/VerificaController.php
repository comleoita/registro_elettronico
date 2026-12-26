<?php

namespace App\Http\Controllers\Protocollo;

use App\Http\Controllers\Controller;
use App\Services\Contrassegno;
use App\Services\CopieProtocollate;
use Illuminate\Http\Request;

/** Chi ha un documento stampato controlla che sia uguale a quello protocollato. */
class VerificaController extends Controller
{
    public function __construct(private Contrassegno $contrassegno) {}

    public function form(Request $request)
    {
        $dati = null;
        if ($request->isMethod('post')) {
            $testo = trim($request->validate(['codice' => 'required|string|max:5000'], ['codice.required' => 'Scrivi il codice che trovi in fondo al documento.'])['codice']);
            if (! str_contains($testo, '#')) {
                return redirect()->route('verifica', preg_replace('/[^0-9a-f-]/', '', strtolower($testo)) ?: '0');
            }
            if (! $dati = $this->contrassegno->leggi($testo)) {
                return back()->withInput()->withErrors('I codici non sono completi o non sono stati firmati da questa scuola.');
            }
        }

        return view('protocollo.verifica', ['dati' => $dati, 'd' => null, 'cercato' => false]);
    }

    public function show(Request $request, string $codice)
    {
        $d = $this->contrassegno->trova($codice);
        $r = $d?->registrazione;

        return response()->view('protocollo.verifica', ['d' => $d, 'r' => $r, 'codice' => $codice, 'cercato' => true, 'dati' => null, 'apre' => $r && $this->apre($request, $r)], $d ? 200 : 404)->header('X-Robots-Tag', 'noindex');
    }

    private function apre(Request $request, $r): bool
    {
        return Contrassegno::libero($r) || ($request->user() && $r->apre($request->user()));
    }

    public function originale(Request $request, string $codice)
    {
        $d = $this->contrassegno->trova($codice) ?? abort(404);
        abort_unless($this->apre($request, $d->registrazione), 403);

        return CopieProtocollate::risposta($d->contenuto(), $d->nome);
    }
}
