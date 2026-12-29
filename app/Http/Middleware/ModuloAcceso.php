<?php

namespace App\Http\Middleware;

use App\Http\Api\Errori;
use App\Support\ModuliRegistro;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chiude le pagine e le API di un modulo che la scuola ha spento. */
class ModuloAcceso
{
    public function handle(Request $request, Closure $next, string $modulo): Response
    {
        if (ModuliRegistro::acceso($modulo)) {
            return $next($request);
        }
        if ($request->is('api/*')) {
            return Errori::risposta('modulo_spento');
        }
        abort_if($request->expectsJson(), 404);

        return response()->view('moduli-registro.spento', ['nome' => ModuliRegistro::TUTTI[$modulo][0], 'adatto' => ModuliRegistro::adatto($modulo)], 404);
    }
}
