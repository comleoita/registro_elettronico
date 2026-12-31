<x-sito.minisito :m="$m" :anteprima="$anteprima" :immagine="$m->copertina?->indirizzo">
    <div @class(['sito-copertina', 'senza-immagine' => ! $m->copertina])><div class="parole"><div><h1>{{ $m->nome }}</h1>@if ($m->descrizione)<p class="mb-0">{{ $m->descrizione }}</p>@endif</div></div>@if ($m->copertina)<img src="{{ $m->copertina->indirizzo }}" alt="{{ $m->copertina->descrizione }}">@endif</div>
    @if ($home?->testo)<div class="container py-5"><div class="sito-testo">{!! \App\Support\VideoEsterno::nelTesto($home->testo) !!}</div></div>@endif
    @if ($notizie->isNotEmpty())<section class="sito-area chiara"><div class="container"><div class="sito-capo"><h2>Notizie</h2><a href="{{ $m->url('notizie') }}">Tutte le notizie</a></div><div class="sito-griglia">@foreach ($notizie as $c)<x-sito.carta-minisito :c="$c" />@endforeach</div></div></section>@endif
    @if ($pagine->isNotEmpty())<section class="sito-area"><div class="container"><h2 class="mb-4">Pagine</h2><div class="sito-griglia">@foreach ($pagine as $c)<x-sito.carta-minisito :c="$c" />@endforeach</div></div></section>@endif
</x-sito.minisito>
