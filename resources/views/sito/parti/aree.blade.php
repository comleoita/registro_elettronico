{{-- Riquadri della home o di una pagina. --}}
@php
    $sito = app(\App\Services\Sito::class);
    $u = auth()->user();
    $livelli = \App\Models\Sito\Contenuto::livelli($u);
    $contenuti = fn (string ...$tipi) => \App\Models\Sito\Contenuto::visibili($u)->with('copertina')->whereIn('tipo', $tipi);
@endphp
@foreach ($aree as $a)
@php
    $quanti = (int) $a->opzione('quanti', 0);
    $foto = ! $a->opzione('senza_immagini');
    // Un elemento collegato a un contenuto si vede solo se il visitatore può aprirlo.
    $elementi = $a->elementi->filter(fn ($e) => ! $e->contenuto_id || ($e->contenuto && $e->contenuto->inLinea() && ($u?->gestisceSito() || in_array($e->contenuto->visibilita, $livelli, true))));
    $titolo = $a->titolo;
@endphp
@if (! $a->visibile)<div class="container"><p class="sito-nascosto">Riquadro nascosto: {{ $a->titolo ?: $a->nome() }}</p></div>@endif
@switch($a->tipo)
    @case('copertina')
        @php $s = $sito->scuola(); @endphp
        @php $img = $a->opzione('immagine') ? \App\Models\Sito\File::archivio()->find($a->opzione('immagine')) : null; @endphp
        <section @class(['sito-copertina', 'senza-immagine' => ! $img])><div class="parole"><div>@if ($s['tipo'])<p>{{ $s['tipo'] }}</p>@endif<{{ $principale ?? false ? 'h1' : 'h2' }}>{{ $s['nome'] }}</{{ $principale ?? false ? 'h1' : 'h2' }}>@if ($x = $a->opzione('sottotitolo') ?: $s['motto'])<p>{{ $x }}</p>@endif<a class="btn btn-outline-light" href="{{ route('sito.sezione.scuola') }}">Vai alla scuola</a></div></div>@if ($img)<img src="{{ $img->indirizzo }}" alt="{{ $img->descrizione }}">@endif</section>
        @break
    @case('notizie')
        @php
            $n = $quanti ?: 3;
            $arg = $a->opzione('argomento');
            $notizie = $a->opzione('mostra') === 'circolari' ? collect() : $contenuti('notizia')->when($arg, fn ($q) => $q->whereHas('argomenti', fn ($x) => $x->whereKey($arg)))->orderByDesc('in_evidenza')->recenti()->limit($n)->get();
            $circolari = $a->opzione('mostra') === 'notizie' || $arg ? collect() : $sito->circolari()->limit($n)->get();
        @endphp
        @if ($notizie->isNotEmpty() || $circolari->isNotEmpty())<section class="sito-area"><div class="container">
            @if ($notizie->isNotEmpty())<div class="sito-capo"><h2>{{ $circolari->isEmpty() && $titolo ? $titolo : 'Notizie' }}</h2><a href="{{ route('sito.elenco.notizia') }}">Leggi tutte<span class="visually-hidden"> le notizie</span></a></div><div class="sito-griglia">@foreach ($notizie as $c)<x-sito.carta :c="$c" :immagini="$foto" />@endforeach</div>@endif
            @if ($circolari->isNotEmpty())<div @class(['sito-capo', 'mt-5' => $notizie->isNotEmpty()])><h2>Circolari</h2><a href="{{ route('sito.circolari') }}">Leggi tutte<span class="visually-hidden"> le circolari</span></a></div><div class="sito-griglia">@foreach ($circolari as $c)<x-sito.circolare :c="$c" />@endforeach</div>@endif
        </div></section>@endif
        @break
    @case('evidenza')
        @if ($elementi->isNotEmpty())<section class="sito-area"><div class="container">@if ($titolo)<div class="sito-capo"><h2>{{ $titolo }}</h2></div>@endif<div class="sito-griglia" style="--colonne: {{ (int) $a->opzione('colonne', 3) }}">@foreach ($elementi as $e)@if ($e->contenuto)<x-sito.carta :c="$e->contenuto" :immagini="$foto" />@endif @endforeach</div></div></section>@endif
        @break
    @case('carosello')
        @php $elementi = $elementi->filter(fn ($e) => $e->file); @endphp
        @if ($elementi->isNotEmpty())<section class="sito-carosello" aria-label="{{ $titolo ?: 'Immagini in evidenza' }}" data-carosello><div class="nastro" tabindex="0">@foreach ($elementi as $e)<div class="lastra"><img src="{{ $e->file->indirizzo }}" alt="{{ $e->file->descrizione }}">@if ($e->titolo || $e->contenuto || $e->testo)<div class="didascalia"><h2 class="h3">@if ($e->destinazione)<a href="{{ $e->destinazione }}">{{ $e->nome }}</a>@else{{ $e->nome }}@endif</h2>{!! $e->testo !!}</div>@endif</div>@endforeach</div>@if ($elementi->count() > 1)<div class="comandi"><button type="button" class="btn btn-primary btn-sm" data-passo="-1">Precedente</button><button type="button" class="btn btn-primary btn-sm" data-passo="1">Successiva</button></div>@endif</section>@endif
        @break
    @case('collegamenti')
        @if ($elementi->isNotEmpty())<section class="sito-area"><div class="container">@if ($titolo)<div class="sito-capo"><h2>{{ $titolo }}</h2></div>@endif<ul class="sito-pulsanti" style="--colonne: {{ (int) $a->opzione('colonne', 3) }}">@foreach ($elementi as $e)<li><a href="{{ $e->destinazione }}">@if ($e->file)<img src="{{ $e->file->indirizzo }}" alt="">@endif<span><strong>{{ $e->nome }}</strong>@if ($e->testo)<br><small>{{ html_entity_decode(strip_tags($e->testo), ENT_QUOTES | ENT_HTML5) }}</small>@endif</span></a></li>@endforeach</ul></div></section>@endif
        @break
    @case('calendario')
        @php $eventi = $contenuti('evento')->where(fn ($q) => $q->where('fine', '>=', today())->orWhere(fn ($w) => $w->whereNull('fine')->where('inizio', '>=', today())))->orderBy('inizio')->limit($quanti ?: 4)->get(); @endphp
        @if ($eventi->isNotEmpty())<section class="sito-area chiara"><div class="container"><div class="sito-capo"><h2>{{ $titolo ?: 'Prossimi eventi' }}</h2><a href="{{ route('sito.eventi') }}">Vai al calendario</a></div>@include('sito.parti.eventi')</div></section>@endif
        @break
    @case('servizi')
        @php $servizi = $contenuti('servizio')->orderByDesc('in_evidenza')->orderBy('ordine')->limit($quanti ?: 6)->get(); @endphp
        @if ($servizi->isNotEmpty())<section class="sito-fascione servizi"><div class="container"><div class="sito-capo"><h2>{{ $titolo ?: 'Servizi' }}</h2><a href="{{ route('sito.sezione.servizi') }}">Vedi tutti<span class="visually-hidden"> i servizi</span></a></div><div class="sito-griglia">@foreach ($servizi as $c)<x-sito.carta :c="$c" :immagini="false" elemento="service-link" />@endforeach</div></div></section>@endif
        @break
    @case('didattica')
        @php $percorsi = $contenuti('percorso')->orderBy('ordine')->orderBy('titolo')->get(); @endphp
        @if ($percorsi->isNotEmpty())<section class="sito-fascione didattica"><div class="container"><div class="row"><div class="col-lg-4"><h2>{{ $titolo ?: 'La didattica' }}</h2><p>I percorsi di studio della scuola, con materie e ore settimanali.</p><a class="btn btn-outline-light" href="{{ route('sito.sezione.didattica') }}">Vai alla didattica</a></div><div class="col-lg-8 sito-domande">@foreach ($percorsi->groupBy(fn ($c) => $c->categoria ?: 'Altri percorsi') as $g => $lista)<details @if ($loop->first) open @endif><summary>{{ $g }}</summary><ul>@foreach ($lista as $c)<li><a href="{{ $c->url }}">{{ $c->titolo }}</a></li>@endforeach</ul></details>@endforeach</div></div></div></section>@endif
        @break
    @case('risorse')
        @php $risorse = $contenuti('progetto', 'scheda')->recenti()->limit($quanti ?: 3)->get(); @endphp
        @php $attivita = $sito->attivita()->limit(max(0, ($quanti ?: 3) - $risorse->count()))->get(); @endphp
        @php $orario = $sito->mostra('orario'); @endphp
        @if ($risorse->isNotEmpty() || $attivita->isNotEmpty() || $orario)<section class="sito-area"><div class="container"><div class="sito-capo"><h2>{{ $titolo ?: 'Esplora le risorse didattiche' }}</h2></div>
            <div class="sito-griglia">@foreach ($risorse as $c)<x-sito.carta :c="$c" :immagini="$foto" />@endforeach @foreach ($attivita as $x)@include('sito.parti.attivita', ['a' => $x])@endforeach</div>
            <ul class="sito-pulsanti mt-4">@if ($orario)<li><a href="{{ route('orari') }}"><x-sito.icona nome="reg-orario" /><span><strong>Orario delle lezioni</strong><br><small>Classi, docenti e aule, anche in PDF</small></span></a></li>@endif<li><a href="{{ route('sito.elenco.progetto') }}"><x-sito.icona nome="reg-extra" /><span><strong>I progetti delle classi</strong></span></a></li></ul></div></section>@endif
        @break
    @case('argomenti')
        @php $argomenti = \App\Models\Sito\Argomento::whereHas('contenuti', fn ($q) => $q->whereIn('sito_contenuti.id', \App\Models\Sito\Contenuto::visibili($u)->select('sito_contenuti.id')))->orderBy('nome')->limit($quanti ?: 12)->get(); @endphp
        @if ($argomenti->isNotEmpty())<section class="sito-area chiara"><div class="container"><div class="sito-capo"><h2>{{ $titolo ?: 'Argomenti' }}</h2><a href="{{ route('sito.argomenti') }}">Vedi tutti<span class="visually-hidden"> gli argomenti</span></a></div>@include('sito.parti.argomenti')</div></section>@endif
        @break
    @case('numeri')
        @if ($sito->mostra('numeri'))<section class="sito-area chiara"><div class="container"><div class="sito-capo"><h2>{{ $titolo ?: 'I numeri della scuola' }}</h2></div>@include('sito.parti.numeri', ['numeri' => $sito->numeri()])</div></section>@endif
        @break
    @case('trasparenza')
        <section class="sito-area"><div class="container"><div class="sito-capo"><h2>{{ $titolo ?: 'Albo e trasparenza' }}</h2></div><ul class="sito-pulsanti"><li><a href="{{ route('sito.albo') }}"><x-sito.icona nome="reg-documenti" /><span><strong>Albo online</strong><br><small>Gli atti in pubblicazione</small></span></a></li><li><a href="{{ route('sito.trasparenza') }}"><x-sito.icona nome="reg-istituto" /><span><strong>Amministrazione trasparente</strong><br><small>Organizzazione, bilanci, bandi</small></span></a></li><li><a href="{{ route('sito.elenco.documento') }}"><x-sito.icona nome="reg-fascicolo" /><span><strong>Le carte della scuola</strong><br><small>PTOF, regolamenti, moduli</small></span></a></li></ul></div></section>
        @break
    @case('testo')
        @if ($a->opzione('testo') || $titolo)<section class="sito-area"><div class="container">@if ($titolo)<h2>{{ $titolo }}</h2>@endif<div class="sito-testo">{!! $a->opzione('testo') !!}</div></div></section>@endif
        @break
    @case('galleria')
        @php $foto = $elementi->pluck('file')->filter(); @endphp
        @if ($foto->isNotEmpty())<section class="sito-area"><div class="container">@if ($titolo)<h2>{{ $titolo }}</h2>@endif @include('sito.parti.galleria', ['colonne' => $a->opzione('colonne', 3)])</div></section>@endif
        @break
    @case('domande')
        @if ($elementi->isNotEmpty())<section class="sito-area"><div class="container">@if ($titolo)<h2>{{ $titolo }}</h2>@endif<div class="sito-domande">@foreach ($elementi as $e)<details><summary>{{ $e->titolo }}</summary><div class="sito-testo">{!! $e->testo !!}</div></details>@endforeach</div></div></section>@endif
        @break
@endswitch
@endforeach
