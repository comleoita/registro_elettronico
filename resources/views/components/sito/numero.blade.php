@props(['c', 'livello' => 'h3'])
{{-- Un numero del giornalino in PDF. --}}
<article class="numero">
    <a class="figura" href="{{ $c->url }}" tabindex="-1" aria-hidden="true">@if ($c->copertina)<img src="{{ $c->copertina->indirizzo }}" alt="" loading="lazy">@else<span>{{ $c->titolo }}</span>@endif</a>
    <{{ $livello }} class="titolo"><a href="{{ $c->url }}">{{ $c->titolo }}</a></{{ $livello }}>
    <p class="firma"><time datetime="{{ $c->data->format('Y-m-d') }}">{{ $c->data->locale('it')->translatedFormat('F Y') }}</time></p>
</article>
