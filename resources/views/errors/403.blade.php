<x-layout titolo="Accesso non consentito">
    <p class="lead">{{ $exception->getMessage() && ! in_array($exception->getStatusCode(), [403, 404, 419, 500]) ? $exception->getMessage() : "Il tuo profilo non può vedere questa pagina o eseguire questa operazione." }}</p>
    <a class="btn btn-primary" href="{{ url('/') }}">Torna alla home</a>
</x-layout>
