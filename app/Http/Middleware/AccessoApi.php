<?php

namespace App\Http\Middleware;

use App\Http\Api\Errori;
use App\Models\Api\Dispositivo;
use App\Services\Api\Dispositivi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/** Riconosce chi chiama le API dal token, senza sessione né cookie, con gli stessi controlli delle pagine web. */
class AccessoApi
{
    /** Richieste al minuto per dispositivo: tutte, e le sole scritture. */
    public const LIMITE = 120;

    public const LIMITE_SCRITTURE = 40;

    public function __construct(private Dispositivi $dispositivi) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Dispositivi::attive()) {
            return Errori::risposta('api_spente');
        }
        // Solo nell'intestazione: negli indirizzi il token finirebbe nei registri dei server.
        if (! $token = $this->token($request)) {
            return $this->rifiuta('token_mancante');
        }
        $t = $this->dispositivi->trova($token);
        $d = $t?->dispositivo;
        if (! $d?->valido()) {
            return $this->rifiuta('token_non_valido');
        }
        if ($t->scade_il <= now()) {
            return $this->rifiuta('token_scaduto');
        }
        if ($motivo = Dispositivi::rifiuto($d->applicazione, $d->user, $d->versione)) {
            $this->dispositivi->revoca($d, $motivo);

            return $this->rifiuta('token_non_valido', $motivo);
        }
        if ($attesa = $this->troppe($request, $d)) {
            return Errori::risposta('troppe_richieste', null, [], ['Retry-After' => $attesa]);
        }
        Auth::setUser($d->user);
        if (ControllaUtente::daCompletare($d->user, $d->metodo)) {
            return Errori::risposta('accesso_da_completare', null, [], [], ['indirizzo' => route('home')]);
        }
        if (ControllaUtente::apiChiusa($d->user, $request)) {
            return Errori::risposta('non_consentito');
        }
        if ($d->ultimo_uso < now()->subMinutes(5)) {
            $d->update(['ultimo_uso' => now(), 'ip' => $request->ip()]);
        }
        $request->attributes->set('dispositivo', $d);
        // Togliendo il gruppo "web" si perde anche la ricerca degli elementi indicati nell'indirizzo: si fa qui, dopo i controlli.
        $r = app(SubstituteBindings::class)->handle($request, $next);
        $r->headers->set('Cache-Control', 'no-store, private');
        $r->headers->set('X-Content-Type-Options', 'nosniff');

        return $r;
    }

    private function token(Request $request): ?string
    {
        return preg_match('/^Bearer\s+([A-Za-z0-9]{40,100})$/i', (string) $request->header('Authorization'), $m) ? $m[1] : null;
    }

    private function rifiuta(string $codice, ?string $messaggio = null): Response
    {
        return Errori::risposta($codice, $messaggio, [], ['WWW-Authenticate' => 'Bearer realm="registro"'.($codice === 'token_mancante' ? '' : ', error="invalid_token"')]);
    }

    /** Secondi da aspettare, o 0 se la richiesta passa. */
    private function troppe(Request $request, Dispositivo $d): int
    {
        $limiti = ['api|'.$d->id => self::LIMITE] + ($request->isMethodSafe() ? [] : ['api-scritture|'.$d->id => self::LIMITE_SCRITTURE]);
        foreach ($limiti as $chiave => $massimo) {
            if (RateLimiter::tooManyAttempts($chiave, $massimo)) {
                return max(1, RateLimiter::availableIn($chiave));
            }
        }
        foreach ($limiti as $chiave => $massimo) {
            RateLimiter::hit($chiave, 60);
        }

        return 0;
    }
}
