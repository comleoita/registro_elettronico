<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Il programma di firma mostra il nome della scuola a cui è collegato. */
class NomeServizioFirma
{
    public function handle(Request $request, Closure $next): Response
    {
        config(['firma-tessera.nome' => impostazione('istituto_nome', 'Registro elettronico')]);

        return $next($request);
    }
}
