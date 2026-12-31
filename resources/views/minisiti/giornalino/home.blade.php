<x-sito.minisito :m="$m" :anteprima="$anteprima" :immagine="$m->copertina?->indirizzo">
    <div class="container prima-pagina">
        @if ($apertura)<div @class(['prima', 'sola' => $accanto->isEmpty()])>
            <x-sito.pezzo :c="$apertura" livello="h2" misura="apertura" />
            @if ($accanto->isNotEmpty())<div class="accanto">@foreach ($accanto as $c)<x-sito.pezzo :c="$c" livello="h2" misura="breve" />@endforeach</div>@endif
        </div>@else<p class="py-5 mb-0">Non ci sono ancora articoli.</p>@endif
        @foreach ($blocchi as $b)<section class="blocco">
            <div class="testatina"><h2>{{ $b['rubrica']['nome'] }}</h2><a href="{{ $m->urlRubrica($b['rubrica']) }}">Tutti gli articoli<span class="visually-hidden"> di {{ $b['rubrica']['nome'] }}</span></a></div>
            <div @class(['colonne', 'uno' => $b['articoli']->count() === 1, 'due' => $b['articoli']->count() === 2])>@foreach ($b['articoli'] as $c)<x-sito.pezzo :c="$c" :rubrica="false" />@endforeach</div>
        </section>@endforeach
        @if ($apertura)<p class="archivio"><a href="{{ $m->url('notizie') }}">Tutti gli articoli del giornalino</a></p>@endif
        @if ($numeri->isNotEmpty())<section class="blocco"><div class="testatina"><h2>Numeri</h2><a href="{{ $m->url('numeri') }}">Tutti i numeri</a></div><div class="edicola">@foreach ($numeri as $c)<x-sito.numero :c="$c" />@endforeach</div></section>@endif
        @if ($giochi->isNotEmpty())<section class="blocco"><div class="testatina"><h2>Giochi</h2><a href="{{ $m->url('giochi') }}">Tutti i giochi</a></div><div class="scaffale">@foreach ($giochi as $g)<x-sito.carta-gioco :g="$g" />@endforeach</div></section>@endif
        @if ($home?->testo)<section class="blocco redazione" aria-label="Presentazione"><div class="sito-testo">{!! \App\Support\VideoEsterno::nelTesto($home->testo) !!}</div></section>@endif
    </div>
</x-sito.minisito>
