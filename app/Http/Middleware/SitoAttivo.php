<?php

namespace App\Http\Middleware;

use App\Services\Sito;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Le pagine del sito esistono solo se è attivo; chi lo cura le vede in anteprima anche prima. */
class SitoAttivo
{
    public function __construct(private Sito $sito) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->sito->raggiungibile($request->user()), 404);

        return $next($request);
    }
}
