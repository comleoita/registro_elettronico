<x-layout titolo="Pagina non trovata">
    <p class="lead">{{ $exception->getMessage() && ! in_array($exception->getStatusCode(), [403, 404, 419, 500]) ? $exception->getMessage() : "La pagina richiesta non esiste o non è più disponibile." }}</p>
    <a class="btn btn-primary" href="{{ url('/') }}">Torna alla home</a>
</x-layout>
