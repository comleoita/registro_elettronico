@props(['m', 'titolo' => null, 'indirizzo' => '', 'descrizione' => null, 'immagine' => null, 'anteprima' => false, 'privata' => false, 'briciole' => []])
{{-- Ossatura delle pagine di un minisito. Dai domini propri non c'è sessione: qui non si usa mai l'utente. --}}
@php
    $servizio = app(\App\Services\Minisiti::class);
    $sito = app(\App\Services\Sito::class);
    $scuola = $sito->scuola();
    $visibile = $m->visibile();
    $voci = $m->voci();
    $pulsanti = $m->collegamenti($m->testata['pulsanti'] ?? []);
    $qui = url()->current();
    $giornale = $m->giornalino();
    $dove = array_filter([impostazione('istituto_indirizzo'), impostazione('istituto_comune')]);
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titolo ? $titolo.' - ' : '' }}{{ $m->nome }} - {{ $scuola['nome'] }}</title>
    @if ($descrizione ?: $m->descrizione)<meta name="description" content="{{ \Illuminate\Support\Str::limit($descrizione ?: $m->descrizione, 200) }}">@endif
    @if ($privata || ! $visibile)<meta name="robots" content="noindex, nofollow">@endif
    <meta property="og:title" content="{{ $titolo ?: $m->nome }}"><meta property="og:site_name" content="{{ $m->nome }}"><meta property="og:url" content="{{ $m->canonico($indirizzo) }}">
    @if ($immagine)<meta property="og:image" content="{{ url($immagine) }}">@endif
    <link rel="canonical" href="{{ $m->canonico($indirizzo) }}">
    <link rel="stylesheet" href="{{ asset('themes/bootstrap-italia/css/bootstrap-italia.min.css') }}">
    <link rel="stylesheet" href="{{ risorsa('css/sito.css') }}">
    <link rel="stylesheet" href="{{ risorsa('css/giochi.css') }}">
    @if ($giornale)<link rel="stylesheet" href="{{ risorsa('css/giornalino.css') }}">@endif
</head>
<body @class(['sito', 'minisito', 'giornalino' => $giornale]) style="{{ $m->stile() }}">
<div class="skiplinks"><a class="visually-hidden-focusable" href="#contenuto">Vai al contenuto</a><a class="visually-hidden-focusable" href="#piede">Vai al piè di pagina</a></div>
@if ($anteprima)<div class="sito-spento non-stampare">@if ($m->sospeso)Minisito sospeso: lo vede solo chi lo cura.@elseif (! $visibile)Anteprima: il minisito non è ancora in linea.@else Curi questo minisito.@endif <a href="{{ route('gestione-minisiti.show', $m) }}">Vai alla gestione</a></div>@endif
<header class="sito-testata non-stampare">
    @if ($m->barra_scuola)<div class="sito-fascia"><div class="container">
        @if ($sito->attivo())<a href="{{ $servizio->scuola('/') }}">{{ $scuola['nome'] }}</a>@else<span>{{ $scuola['nome'] }}</span>@endif
        @if ($m->testata['sopra'] ?? null)<span>{{ $m->testata['sopra'] }}</span>@endif
    </div></div>@endif
    <div @class(['sito-centro', 'mini-testata', 'testata-giornale' => $giornale])><div class="container">
        <button class="sito-apri" type="button" aria-expanded="false" aria-controls="menu-sito" data-apri-menu><x-sito.icona nome="burger" /><span class="visually-hidden">Apri il menu</span></button>
        <a class="sito-marchio" href="{{ $m->url() }}">@if ($m->logo)<img src="{{ $m->logo->indirizzo }}" alt="">@endif<span>@if ($giornale && ! $titolo)<h1>{{ $m->nome }}</h1>@else<strong>{{ $m->nome }}</strong>@endif @if ($m->testata['motto'] ?? null)<span class="riga">{{ $m->testata['motto'] }}</span>@endif</span></a>
        @if ($pulsanti)<div class="mini-pulsanti">@foreach ($pulsanti as $p)<a href="{{ $p['url'] }}">{{ $p['nome'] }}</a>@endforeach</div>@endif
    </div></div>
    <nav class="sito-menu" id="menu-sito" aria-label="Principale"><div class="container">
        <button class="sito-chiudi" type="button" data-chiudi-menu><x-sito.icona nome="close" /><span>Chiudi</span></button>
        <ul>
            @foreach ($voci as $n => $v)<li class="voce">
                @if ($v['voci'])<button type="button" aria-expanded="false" aria-controls="voci-{{ $n }}">{{ $v['nome'] }}<x-sito.icona nome="expand" /></button>
                    <div class="sito-tendina" id="voci-{{ $n }}"><ul><li><a href="{{ $v['url'] }}" @if ($v['url'] === $qui) aria-current="page" @endif><strong>{{ $v['nome'] }}</strong></a></li>@foreach ($v['voci'] as $x)<li><a href="{{ $x['url'] }}" @if ($x['url'] === $qui) aria-current="page" @endif>{{ $x['nome'] }}</a></li>@endforeach</ul></div>
                @else<a href="{{ $v['url'] }}" @if ($v['url'] === $qui) aria-current="page" @endif>{{ $v['nome'] }}</a>@endif
            </li>@endforeach
        </ul>
    </div></nav>
</header>
<main id="contenuto">
    @if ($titolo)<div class="container"><nav class="breadcrumb-container" aria-label="Percorso di navigazione"><ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ $m->url() }}">Inizio</a><span class="separator">/</span></li>
        @foreach ($briciole as $n => $url)<li class="breadcrumb-item"><a href="{{ $url }}">{{ $n }}</a><span class="separator">/</span></li>@endforeach
        <li class="breadcrumb-item active" aria-current="page">{{ $titolo }}</li></ol></nav></div>@endif
    {{ $slot }}
</main>
<footer id="piede" class="sito-piede mini-piede non-stampare"><div class="container">
    @if (($m->piede['testo'] ?? null) || ($m->piede['colonne'] ?? null))<div class="sito-colonne">
        @if ($m->piede['testo'] ?? null)<div class="sito-testo">{!! $m->piede['testo'] !!}</div>@endif
        @foreach ($m->piede['colonne'] ?? [] as $c)@if ($x = $m->collegamenti($c['voci']))<div><h2>{{ $c['titolo'] }}</h2><ul>@foreach ($x as $v)<li><a href="{{ $v['url'] }}">{{ $v['nome'] }}</a></li>@endforeach</ul></div>@endif @endforeach
    </div>@endif
    <ul class="sito-legali">@foreach ($servizio->legali($m) as $n => $url)<li><a href="{{ $url }}">{{ $n }}</a></li>@endforeach</ul>
    <p class="sito-recapiti">{{ $m->nome }} è un sito di <strong>{{ $scuola['nome'] }}</strong>@if ($dove), {{ implode(', ', $dove) }}@endif @if ($x = impostazione('istituto_codice'))<br>Codice meccanografico: {{ $x }}@endif</p>
</div></footer>
<script src="{{ risorsa('js/sito.js') }}"></script>
</body>
</html>
