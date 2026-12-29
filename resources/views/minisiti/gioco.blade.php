{{-- La partita si gioca tutta nel browser (public/js/giochi.js): qui non serve una sessione. --}}
@php($dati = $g->perGiocare())
<x-sito.minisito :m="$m" :anteprima="$anteprima" :titolo="$g->titolo" :indirizzo="'giochi/'.$g->slug" :descrizione="$dati['istruzioni']" :immagine="$g->copertina?->indirizzo" :privata="! $g->inLinea()" :briciole="['Giochi' => $m->url('giochi')]">
    <div class="container pagina-gioco">
        @if (! $g->inLinea())<p class="sito-nascosto">Anteprima: i visitatori non lo vedono.</p>@endif
        <h1>{{ $g->titolo }}</h1>
        <p class="istruzioni">{{ $dati['istruzioni'] }}</p>
        <noscript><p>Per giocare serve JavaScript.</p></noscript>
        <div class="gioco" data-gioco><script type="application/json">@json($dati + ['url' => $m->canonico('giochi/'.$g->slug)])</script></div>
        @if ($altri->isNotEmpty())<section class="altri-giochi"><h2>Altri giochi</h2><div class="scaffale">@foreach ($altri as $x)<x-sito.carta-gioco :g="$x" />@endforeach</div></section>@endif
    </div>
    <script src="{{ risorsa('js/giochi.js') }}" defer></script>
</x-sito.minisito>
