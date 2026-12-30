<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Minisiti\PubblicoController;
use App\Models\Sito\Minisito;
use App\Services\Cns;
use App\Services\Dominio;
use App\Services\Minisiti;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Domini dei minisiti. Sta prima delle rotte, della sessione e dei cookie: da questi domini si leggono
 * soltanto le pagine del minisito, mai l'accesso o altre parti del registro. L'elenco viene dal database
 * (con cache), quindi un dominio nuovo vale subito, anche con le rotte in cache.
 */
class DominioMinisito
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = rtrim(strtolower($request->getHost()), '.');
        if ($host === Minisiti::hostPrincipale()) {
            return $next($request);
        }
        // L'indirizzo della CNS chiede il certificato della carta: serve solo a leggerla.
        if ($cns = rescue(fn () => parse_url(Cns::indirizzo(), PHP_URL_HOST), null, false)) {
            if ($host === strtolower($cns)) {
                return $request->is('accesso/cns/carta') ? $next($request) : $this->protetta(response('', 404));
            }
        }
        // scuola.edu.it, www e registro: un solo indirizzo vero, così accesso, cookie e collegamenti restano gli stessi.
        if ($request->isMethodCacheable() && ! $request->is('api', 'api/*') && ($a = rescue(fn () => $this->principale($request, $host), null, false))) {
            return $this->protetta(redirect()->away($a));
        }
        // Durante l'installazione il database può non esserci ancora.
        $id = rescue(Minisiti::domini(...), [], false)[$host] ?? null;
        if ($id === null) {
            $noti = Minisiti::hostNoti();

            return $noti && ! in_array($host, $noti, true) ? $this->protetta(response()->view('minisiti.assente', status: 404)) : $next($request);
        }
        if (! $request->isMethodCacheable()) {
            return $this->protetta(response('', 405, ['Allow' => 'GET, HEAD']));
        }
        // Se la scuola condivide i cookie fra sottodomini, qui non devono valere.
        $request->cookies->replace([]);
        $request->headers->remove('Authorization');
        $request->attributes->set('minisito', $id);
        $m = Minisito::find($id);

        return $this->protetta($m?->visibile() ? app(PubblicoController::class)->daDominio($request, $m) : response()->view('minisiti.assente', status: 404));
    }

    /** Si rimanda solo quando il registro è già configurato sull'indirizzo principale: altrimenti si finirebbe su un nome che non risponde. */
    private function principale(Request $request, string $host): ?string
    {
        if (! in_array($host, Dominio::altri(), true) || Dominio::principale() !== Minisiti::hostPrincipale()) {
            return null;
        }
        $accesso = $host === impostazione('dominio_registro') && $request->path() === '/';

        return rtrim((string) config('app.url'), '/').($accesso ? '/login' : $request->getRequestUri());
    }

    private function protetta(Response $r): Response
    {
        $r->headers->set('X-Frame-Options', 'DENY');
        $r->headers->set('X-Content-Type-Options', 'nosniff');
        $r->headers->set('Referrer-Policy', 'same-origin');

        return $r;
    }
}
