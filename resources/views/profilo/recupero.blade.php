<x-layout titolo="Codici di recupero">
    <x-scheda>
        <p><strong>Conservali ora: non saranno più mostrati.</strong> Se perdi il telefono, al posto del codice dell'app puoi usarne uno. Ognuno vale una sola volta.</p>
        <ul class="codici-recupero">@foreach ($codici as $c)<li>{{ $c }}</li>@endforeach</ul>
        <p class="mb-0 non-stampare"><a class="btn btn-primary" href="{{ route('home') }}">Li ho conservati</a></p>
    </x-scheda>
</x-layout>
