<x-sito.minisito :m="$m" :anteprima="$anteprima" :titolo="$titolo" :indirizzo="$indirizzo" :privata="$cerca !== ''">
    <div class="container pagina-elenco"><h1>{{ $titolo }}</h1>
        @if ($indirizzo === 'notizie')<form class="cerca-articoli" role="search" action="{{ $m->url('notizie') }}"><label for="cerca-articoli">Cerca fra gli articoli</label><div><input type="search" id="cerca-articoli" name="cerca" value="{{ $cerca }}" maxlength="80"><button class="btn btn-primary">Cerca</button></div></form>@endif
        @if ($cerca !== '')<p role="status">{{ $articoli->total() === 1 ? 'Un articolo' : $articoli->total().' articoli' }} con "{{ $cerca }}". <a href="{{ $m->url('notizie') }}">Mostra tutti</a></p>@endif
        @if ($articoli->isEmpty() && $cerca === '')<p>Non ci sono ancora articoli.</p>@endif
        <div class="lista-articoli">@foreach ($articoli as $c)<x-sito.pezzo :c="$c" livello="h2" misura="riga" :rubrica="$indirizzo === 'notizie'" />@endforeach</div>
        {{ $articoli->links('pagine') }}
    </div>
</x-sito.minisito>
