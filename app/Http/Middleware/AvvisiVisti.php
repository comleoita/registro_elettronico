<?php

namespace App\Http\Middleware;

use App\Models\Avviso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un avviso si spegne da solo quando la persona apre la pagina a cui porta o vi completa un'attività, anche senza passare dal pannello. */
class AvvisiVisti
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if (! $u || $request->expectsJson() || $request->routeIs('avvisi.*', 'logout') || ControllaUtente::daCompletare($u)) {
            return $next($request);
        }
        if ($request->isMethod('GET')) {
            // Prima della pagina, così il numero nella testata è già giusto.
            Avviso::visti($u, self::indirizzi($request));

            return $next($request);
        }
        $risposta = $next($request);
        $errori = $request->hasSession() && $request->session()->has('errors');
        if ($risposta->getStatusCode() < 400 && ! $errori) {
            Avviso::visti($u, self::indirizzi($request));
        }

        return $risposta;
    }

    /**
     * La pagina stessa e quelle che la contengono: /riunioni/4/verbale vale anche per /riunioni/4.
     * Un elenco come /elezioni conta solo se è la pagina aperta.
     * La pagina iniziale no: si apre a ogni accesso e l'avviso sparirebbe prima di essere visto.
     *
     * @return list<string>
     */
    private static function indirizzi(Request $request): array
    {
        $parti = array_values(array_filter(explode('/', $request->path()), fn ($p) => $p !== ''));
        $url = [];
        for ($n = count($parti); $n > 0; $n--) {
            if ($n === count($parti) || ctype_digit($parti[$n - 1])) {
                $url[] = '/'.implode('/', array_slice($parti, 0, $n));
            }
        }
        if ($url && $request->getQueryString()) {
            $url[] = $url[0].'?'.$request->getQueryString();
        }

        return $url;
    }
}
