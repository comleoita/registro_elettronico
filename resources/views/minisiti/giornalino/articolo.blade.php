@php($r = $c->rubrica)
<x-sito.minisito :m="$m" :anteprima="$anteprima" :titolo="$c->titolo" :indirizzo="$c->percorso" :descrizione="$c->abstract" :immagine="$c->copertina?->indirizzo" :privata="! $c->inLinea()" :briciole="$c->tipo === 'numero' ? ['Numeri' => $m->url('numeri')] : ($r ? [$r['nome'] => $m->urlRubrica($r)] : ['Articoli' => $m->url('notizie')])">
    <div class="container"><article class="articolo">
        @if ($proposta)<p class="sito-nascosto">Modifiche proposte: i visitatori vedono ancora il testo precedente.</p>@elseif (! $c->inLinea())<p class="sito-nascosto">Anteprima: i visitatori non lo vedono.</p>@endif
        @if ($r)<p class="occhiello"><a href="{{ $m->urlRubrica($r) }}">{{ $r['nome'] }}</a></p>@endif
        <h1>{{ $c->titolo }}</h1>
        @if ($c->sommario)<p class="sommario">{{ $c->sommario }}</p>@endif
        <p class="firma">@if ($c->firma)<span>di {{ $c->firma }}</span>, @endif<time datetime="{{ $c->data->format('Y-m-d') }}">{{ $c->data->locale('it')->translatedFormat('j F Y') }}</time></p>
        @if ($c->copertina)<img @class(['foto', 'copertina-numero' => $c->tipo === 'numero']) src="{{ $c->copertina->indirizzo }}" alt="{{ $c->copertina->descrizione }}">@endif
        @if ($c->tipo === 'numero' && $c->allegato)<p class="scarica"><a class="btn btn-primary" href="{{ $c->allegato->indirizzo }}">Leggi il numero (PDF, {{ $c->allegato->peso }})</a></p>@endif
        @if ($c->testo)<div class="sito-testo">{!! \App\Support\VideoEsterno::nelTesto($c->testo) !!}</div>@endif
    </article>
    @if ($altri->isNotEmpty())<section class="blocco"><div class="testatina"><h2>Altri articoli di {{ $r['nome'] }}</h2></div><div @class(['colonne', 'uno' => $altri->count() === 1, 'due' => $altri->count() === 2])>@foreach ($altri as $x)<x-sito.pezzo :c="$x" :rubrica="false" />@endforeach</div></section>@endif
    </div>
</x-sito.minisito>
