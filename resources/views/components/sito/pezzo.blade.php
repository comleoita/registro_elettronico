@props(['c', 'livello' => 'h3', 'misura' => 'normale', 'rubrica' => true])
{{-- Un articolo del giornalino in prima pagina o in un elenco: apertura, normale o breve (senza foto). --}}
@php($r = $rubrica ? $c->rubrica : null)
<article @class(['pezzo', $misura, 'senza-foto' => ! $c->copertina])>
    @if ($c->copertina && $misura !== 'breve')<a class="figura" href="{{ $c->url }}" tabindex="-1" aria-hidden="true"><img src="{{ $misura === 'apertura' ? $c->copertina->indirizzo : $c->copertina->miniatura }}" alt="" @if ($misura !== 'apertura') loading="lazy" @endif></a>@endif
    <div>
        @if ($r)<p class="occhiello"><a href="{{ $c->minisito->urlRubrica($r) }}">{{ $r['nome'] }}</a></p>@endif
        <{{ $livello }} class="titolo"><a href="{{ $c->url }}">{{ $c->titolo }}</a></{{ $livello }}>
        @if ($misura !== 'breve')<p class="sommario">{{ $c->abstract }}</p>@endif
        <p class="firma">@if ($c->firma)<span>di {{ $c->firma }}</span>, @endif<time datetime="{{ $c->data->format('Y-m-d') }}">{{ $c->data->locale('it')->translatedFormat('j F Y') }}</time></p>
    </div>
</article>
