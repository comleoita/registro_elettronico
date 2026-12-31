<x-sito.minisito :m="$m" :anteprima="$anteprima" :titolo="$c->titolo" :indirizzo="$c->percorso" :descrizione="$c->abstract" :immagine="$c->copertina?->indirizzo" :privata="! $c->inLinea()" :briciole="$c->tipo === 'notizia' ? ['Notizie' => $m->url('notizie')] : []">
    @if ($proposta)<div class="container"><p class="sito-nascosto">Modifiche proposte: i visitatori vedono ancora il testo precedente.</p></div>@elseif (! $c->inLinea())<div class="container"><p class="sito-nascosto">Anteprima: i visitatori non lo vedono.</p></div>@endif
    <x-sito.testata :titolo="$c->titolo" :testo="$c->sommario">@if ($c->tipo === 'notizia')<p class="small mt-2 mb-0">{{ $c->data->locale('it')->translatedFormat('j F Y') }}</p>@endif</x-sito.testata>
    @if ($c->copertina)<div class="container"><img class="sito-figura" src="{{ $c->copertina->indirizzo }}" alt="{{ $c->copertina->descrizione }}"></div>@endif
    <div class="container py-4"><div class="sito-testo">{!! \App\Support\VideoEsterno::nelTesto($c->testo) !!}</div></div>
</x-sito.minisito>
