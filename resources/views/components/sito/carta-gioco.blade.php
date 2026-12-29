@props(['g', 'livello' => 'h3'])
{{-- Un gioco del minisito in un elenco. --}}
<article class="carta-gioco-elenco">
    <a class="figura" href="{{ $g->url }}" tabindex="-1" aria-hidden="true">@if ($g->copertina)<img src="{{ $g->copertina->miniatura }}" alt="" loading="lazy">@else<x-sito.disegno-gioco :tipo="$g->tipo" />@endif</a>
    <{{ $livello }} class="titolo"><a href="{{ $g->url }}">{{ $g->titolo }}</a></{{ $livello }}>
    <p>{{ $g->nome_tipo }}</p>
</article>
