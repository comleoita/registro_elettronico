<x-layout titolo="Operazione non possibile">
    <p class="lead">{{ $exception->getMessage() && ! in_array($exception->getStatusCode(), [403, 404, 419, 500]) ? $exception->getMessage() : "L'operazione non è consentita nello stato attuale." }}</p>
    <a class="btn btn-primary" href="{{ url('/') }}">Torna alla home</a>
</x-layout>
