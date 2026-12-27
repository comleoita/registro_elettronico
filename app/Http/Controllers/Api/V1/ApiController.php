<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Azioni\Esito;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/** Forma comune delle risposte. Permessi e regole stanno nelle azioni usate anche dalle pagine. */
abstract class ApiController extends Controller
{
    private const FORMATO = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    protected function dati(mixed $dati, array $altro = []): JsonResponse
    {
        return response()->json(['dati' => $dati] + $altro, 200, [], self::FORMATO);
    }

    /** Elenco intero: ogni voce passa dalla sua risorsa. */
    protected function lista(iterable $righe, callable $risorsa): JsonResponse
    {
        return $this->dati(self::tutte($righe, $risorsa));
    }

    protected function pagine(LengthAwarePaginator $p, callable $risorsa): JsonResponse
    {
        return $this->dati(self::tutte($p->items(), $risorsa), ['meta' => ['pagina' => $p->currentPage(), 'per_pagina' => $p->perPage(), 'totale' => $p->total(), 'pagine' => $p->lastPage()]]);
    }

    protected function riuscita(Esito $e): JsonResponse
    {
        return $this->dati(['messaggio' => $e->messaggio !== '' ? $e->messaggio : 'Fatto.', 'id' => $e->id(), 'avvisi' => array_values($e->avvisi)]);
    }

    public static function tutte(iterable $righe, callable $risorsa): array
    {
        return array_values(collect($righe)->map(fn ($r) => $risorsa($r))->all());
    }
}
