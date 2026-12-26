<x-layout titolo="Nuova elezione" :percorso="['Elezioni' => route('elezioni.index')]">
    <p class="lead">Che cosa si elegge?</p>
    <div class="scelta-tipi">@foreach (config('elezioni.tipi') as $k => $t)
        @if (\App\Services\Elezioni::attiva($k))<a href="{{ route('elezioni.create', ['tipo' => $k]) }}"><strong>{{ $t['nome'] }}</strong><span>{{ $t['descrizione'] }}</span></a>
        @else<div><strong>{{ $t['nome'] }}</strong><span>Va prima attivato dal dirigente nella <a href="{{ route('elezioni.index') }}">pagina delle elezioni</a>.</span></div>@endif
    @endforeach</div>
</x-layout>
