@props(['c', 'immagini' => true, 'livello' => 'h3', 'elemento' => null])
{{-- Un contenuto in un elenco. --}}
<article class="sito-carta">
    @if ($immagini && $c->copertina)<a class="figura" href="{{ $c->url }}" tabindex="-1" aria-hidden="true"><img src="{{ $c->copertina->miniatura }}" alt="" loading="lazy"></a>@endif
    <div class="corpo">
        <p class="sopra">@if ($c->tipo === 'evento'){{ $c->periodo }}@else{{ $c->categoria ?: $c->tipo('nome') }}@if (in_array($c->tipo, ['notizia', 'documento', 'scheda'], true)) - <time datetime="{{ $c->data->format('Y-m-d') }}">{{ $c->data->format('d/m/Y') }}</time>@endif @endif</p>
        <{{ $livello }} class="titolo"><a href="{{ $c->url }}" @if ($elemento) data-element="{{ $elemento }}" @endif>{{ $c->titolo }}</a></{{ $livello }}>
        <p class="mb-0">{{ $c->abstract }}</p>
        @if ($c->tipo === 'servizio' && $c->dato('sospeso'))<p class="mt-2 mb-0"><span class="badge bg-warning text-dark">Servizio sospeso</span></p>@endif
    </div>
</article>
