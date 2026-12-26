@props(['c', 'livello' => 'h3'])
{{-- Pagina o notizia di un minisito in un elenco. --}}
<article class="sito-carta">
    @if ($c->copertina)<a class="figura" href="{{ $c->url }}" tabindex="-1" aria-hidden="true"><img src="{{ $c->copertina->miniatura }}" alt="" loading="lazy"></a>@endif
    <div class="corpo">
        @if ($c->tipo === 'notizia')<p class="sopra"><time datetime="{{ $c->data->format('Y-m-d') }}">{{ $c->data->format('d/m/Y') }}</time></p>@endif
        <{{ $livello }} class="titolo"><a href="{{ $c->url }}">{{ $c->titolo }}</a></{{ $livello }}>
        <p class="mb-0">{{ $c->abstract }}</p>
    </div>
</article>
