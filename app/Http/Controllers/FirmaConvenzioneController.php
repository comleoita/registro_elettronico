<?php

namespace App\Http\Controllers;

use App\Models\Fsl\Collegamento;
use App\Services\FirmaConvenzioni;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/** Pagina per il legale rappresentante di una struttura, che non ha un account. */
class FirmaConvenzioneController extends Controller
{
    /** Minuti in cui la pagina resta aperta dopo la conferma dei dati. */
    private const MINUTI = 60;

    public function __construct(private FirmaConvenzioni $servizio) {}

    private function collegamento(string $token): ?Collegamento
    {
        return FirmaConvenzioni::attiva() ? Collegamento::conToken($token) : null;
    }

    private static function chiave(Collegamento $l): string
    {
        return "firma-convenzione.{$l->id}";
    }

    private function confermato(Request $request, Collegamento $l): bool
    {
        return (int) $request->session()->get(self::chiave($l)) > now()->subMinutes(self::MINUTI)->timestamp;
    }

    private function pagina(string $passo, ?Collegamento $l = null, int $stato = 200)
    {
        return response()->view('scuola-lavoro.firma-azienda', ['passo' => $passo, 'l' => $l, 'c' => $l?->convenzione], $stato)
            ->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function show(Request $request, string $token)
    {
        $l = $this->collegamento($token);

        return match (true) {
            // Nessuna differenza fra un indirizzo inventato e uno scaduto.
            ! $l || (! $l->firmato_il && ! $l->aperto()) => $this->pagina('chiuso', null, 404),
            ! $this->confermato($request, $l) => $this->pagina($l->firmato_il ? 'fatto' : 'dati'),
            $l->firmato_il !== null => $this->pagina('fatto', $l),
            default => $this->pagina('firma', $l),
        };
    }

    public function conferma(Request $request, string $token)
    {
        $dati = $request->validate(['partita_iva' => 'required|string|max:20', 'codice_fiscale' => 'required|string|max:20']);
        $l = $this->collegamento($token);
        if (! $l?->aperto()) {
            return $this->pagina('chiuso', null, 404);
        }
        if (! $this->servizio->conferma($l, $dati['partita_iva'], $dati['codice_fiscale'])) {
            return back()->withErrors('I dati non corrispondono a quelli indicati dalla scuola. Dopo '.Collegamento::TENTATIVI.' errori il collegamento si blocca.');
        }
        $request->session()->regenerate();
        $request->session()->put(self::chiave($l), now()->timestamp);

        return redirect()->route('convenzione.firma', $token);
    }

    public function pdf(Request $request, string $token)
    {
        $l = $this->collegamento($token);
        if (! $l?->aperto() || ! $this->confermato($request, $l)) {
            return redirect()->route('convenzione.firma', $token);
        }

        return response($this->servizio->documento($l), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$l->convenzione->codice.'.pdf"', 'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex']);
    }

    public function carica(Request $request, string $token)
    {
        $l = $this->collegamento($token);
        if (! $l?->aperto() || ! $this->confermato($request, $l)) {
            return redirect()->route('convenzione.firma', $token);
        }
        $request->validate(['file' => ['required', 'file', 'max:'.intdiv(config('firma_esterna.massimo'), 1024)]], ['file.required' => 'Scegli il file firmato.', 'file.max' => 'Il file supera 10 MB.']);
        // Ogni controllo costa e interroga il certificatore.
        if (! RateLimiter::attempt("firma-convenzione-{$l->id}", 10, fn () => true, 600)) {
            return back()->withErrors('Troppi caricamenti in poco tempo: riprova fra dieci minuti.');
        }
        try {
            $this->servizio->ricevi($l, $request->file('file')->getContent());
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('convenzione.firma', $token);
    }
}
