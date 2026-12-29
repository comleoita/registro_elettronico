<x-sito.minisito :m="$m" :anteprima="$anteprima" titolo="Numeri" indirizzo="numeri">
    <div class="container pagina-elenco"><h1>Numeri</h1>
        @if ($numeri->isEmpty())<p>Non ci sono ancora numeri.</p>@endif
        <div class="edicola">@foreach ($numeri as $c)<x-sito.numero :c="$c" livello="h2" />@endforeach</div>{{ $numeri->links('pagine') }}
    </div>
</x-sito.minisito>
