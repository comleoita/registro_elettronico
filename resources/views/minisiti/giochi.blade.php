<x-sito.minisito :m="$m" :anteprima="$anteprima" titolo="Giochi" indirizzo="giochi">
    <div class="container pagina-elenco py-4"><h1 class="mb-4">Giochi</h1>
        @if ($giochi->isEmpty())<p>Non ci sono ancora giochi.</p>@endif
        <div class="scaffale">@foreach ($giochi as $g)<x-sito.carta-gioco :g="$g" livello="h2" />@endforeach</div>{{ $giochi->links('pagine') }}
    </div>
</x-sito.minisito>
