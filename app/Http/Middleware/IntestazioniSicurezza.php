<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IntestazioniSicurezza
{
    public function handle(Request $request, Closure $next): Response
    {
        $r = $next($request);
        $r->headers->set('X-Frame-Options', 'DENY');
        $r->headers->set('X-Content-Type-Options', 'nosniff');
        $r->headers->set('Referrer-Policy', 'same-origin');
        if ($request->user()) {
            // Su computer condivisi le pagine non devono restare in cache dopo l'uscita.
            $r->headers->set('Cache-Control', 'no-store, private');
        }

        return $r;
    }
}
