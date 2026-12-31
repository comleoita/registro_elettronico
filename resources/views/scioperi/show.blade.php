@use('App\Models\Scioperi\Sciopero')
<x-layout :titolo="$s->nome" :percorso="['Scioperi' => route('scioperi.index')]">
    <x-slot:azioni>
        <a class="btn btn-primary btn-sm" href="{{ route('scioperi.foglio', $s) }}">Foglio delle firme (A3)</a>
        @if ($s->attivo())<a class="btn btn-outline-primary btn-sm" href="{{ route('scioperi.edit', $s) }}">Modifica</a>@endif
    </x-slot:azioni>
    @if ($s->stato === 'revocato')<div class="alert alert-info">Lo sciopero è stato revocato: risposte e presenze sono state cancellate.</div>@endif
    @if ($vietato)<div class="alert alert-warning">Controlla la data. {{ $vietato }}</div>@endif
    <ul class="nav nav-tabs mb-4">@foreach ($schede as $k => $n)<li class="nav-item"><a @class(['nav-link', 'active' => $k === $scheda]) @if ($k === $scheda) aria-current="page" @endif href="{{ route('scioperi.show', ['sciopero' => $s, 'scheda' => $k]) }}">{{ $n }}</a></li>@endforeach</ul>
    @include("scioperi.schede.$scheda")
</x-layout>
