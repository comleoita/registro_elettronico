<x-layout titolo="Pagina non attiva">
    <p class="lead">La scuola non usa "{{ $nome }}" in questo registro.</p>
    @can('dirigenza')<p>Per usarlo, accendi il modulo. I dati inseriti prima ci sono ancora.</p><a class="btn btn-primary" href="{{ route('impostazioni.moduli') }}">Moduli del registro</a>@else<a class="btn btn-primary" href="{{ url('/') }}">Torna alla home</a>@endcan
</x-layout>
