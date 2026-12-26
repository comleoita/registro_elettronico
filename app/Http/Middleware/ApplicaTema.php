<?php

namespace App\Http\Middleware;

use App\Services\GestoreTemi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplicaTema
{
    public function __construct(private GestoreTemi $temi) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->temi->attivo() !== GestoreTemi::PREDEFINITO) {
            $this->temi->registra($this->temi->attivo());
        }

        return $next($request);
    }
}
