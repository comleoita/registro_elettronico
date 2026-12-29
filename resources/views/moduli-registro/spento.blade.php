<x-layout titolo="Pagina non attiva">
    <p class="lead">La scuola non usa "{{ $nome }}" in questo registro.</p>
    @if (! $adatto)<p>Riguarda solo la secondaria di II grado, che questa scuola non ha.</p><a class="btn btn-primary" href="{{ url('/') }}">Torna alla home</a>@elsecan('dirigenza')<p>Per usarlo, attiva il modulo. I dati inseriti prima ci sono ancora.</p><a class="btn btn-primary" href="{{ route('impostazioni.moduli') }}">Moduli del registro</a>@else<a class="btn btn-primary" href="{{ url('/') }}">Torna alla home</a>@endif
</x-layout>
