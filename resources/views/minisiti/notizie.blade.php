<x-sito.minisito :m="$m" :anteprima="$anteprima" titolo="Notizie" indirizzo="notizie">
    <x-sito.testata titolo="Notizie" />
    <div class="container py-4">@if ($notizie->isEmpty())<p>Non ci sono ancora notizie.</p>@else<div class="sito-griglia">@foreach ($notizie as $c)<x-sito.carta-minisito :c="$c" livello="h2" />@endforeach</div>{{ $notizie->links('pagine') }}@endif</div>
</x-sito.minisito>
