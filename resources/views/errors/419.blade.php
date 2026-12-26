<x-layout titolo="Sessione scaduta">
    <p class="lead">{{ $exception->getMessage() && ! in_array($exception->getStatusCode(), [403, 404, 419, 500]) ? $exception->getMessage() : "Per sicurezza la sessione è scaduta: torna alla pagina precedente, ricaricala e riprova." }}</p>
    <a class="btn btn-primary" href="{{ url('/') }}">Torna alla home</a>
</x-layout>
