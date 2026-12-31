@props(['titolo' => null, 'sezione' => null, 'percorso' => [], 'descrizione' => null, 'immagine' => null, 'privata' => false, 'aggiornata' => null, 'intera' => false, 'contenuto' => null])
{{-- Ossatura del sito pubblico, secondo il modello per le scuole di Designers Italia. --}}
@php
    $sito = app(\App\Services\Sito::class);
    $scuola = $sito->scuola();
    $u = auth()->user();
    $menu = $sito->menu($u);
    $argomentiMenu = $sito->argomentiMenu();
    $attributi = config('sito.elementi');
    $logo = logo_scuola();
    $sociali = $sito->sociali();
    $pagine = \App\Models\Sito\Contenuto::whereIn('id', array_filter([impostazione('sito_pagina_privacy'), impostazione('sito_pagina_note')]))->get()->keyBy('id');
    $privacy = $pagine->get(impostazione('sito_pagina_privacy'));
    $note = $pagine->get(impostazione('sito_pagina_note'));
    $nomeSezione = $sezione ? (config('sito.sezioni')[$sezione] ?? null) : null;
    $tel = fn ($t) => 'tel:'.preg_replace('/[^\d+]/', '', $t);
    $erroreAccesso = ! $u && $errors->has('username');
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titolo ? $titolo.' - ' : '' }}{{ $scuola['nome'] }}</title>
    @if ($descrizione)<meta name="description" content="{{ \Illuminate\Support\Str::limit($descrizione, 200) }}">@endif
    @if ($privata || ! $sito->attivo())<meta name="robots" content="noindex, nofollow">@endif
    <meta property="og:title" content="{{ $titolo ?: $scuola['nome'] }}"><meta property="og:site_name" content="{{ $scuola['nome'] }}"><meta property="og:url" content="{{ url()->current() }}">
    @if ($immagine)<meta property="og:image" content="{{ url($immagine) }}">@endif
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="{{ $contenuto?->tipo === 'notizia' ? 'article' : 'website' }}"><meta property="og:locale" content="it_IT">
    @if ($descrizione)<meta property="og:description" content="{{ \Illuminate\Support\Str::limit($descrizione, 200) }}">@endif
    <link rel="alternate" type="application/rss+xml" title="Novità" href="{{ route('sito.feed') }}">
    <link rel="alternate" type="text/calendar" title="Eventi" href="{{ route('sito.calendario') }}">
    <link rel="sitemap" type="application/xml" href="{{ route('sito.mappa') }}">
    @if (! $privata && $sito->attivo())<script type="application/ld+json">{!! app(\App\Services\SitoAperto::class)->strutturati($titolo, $percorso, $contenuto) !!}</script>@endif
    <link rel="stylesheet" href="{{ asset('themes/bootstrap-italia/css/bootstrap-italia.min.css') }}">
    {{ $testa ?? '' }}
    <link rel="stylesheet" href="{{ risorsa('css/sito.css') }}">
</head>
<body @class(['sito', 'sezione-'.$sezione => $sezione])>
<div class="skiplinks"><a class="visually-hidden-focusable" href="#contenuto">Vai al contenuto</a><a class="visually-hidden-focusable" href="#piede">Vai al piè di pagina</a></div>
@if (! $sito->attivo())<div class="sito-spento non-stampare">Anteprima: il sito non è ancora in linea. <a href="{{ route($u->gestisceSito() ? 'gestione-sito.index' : 'gestione-sito.contenuti') }}">Torna alla gestione</a></div>@endif
<header class="sito-testata non-stampare">
    <div class="sito-fascia"><div class="container">
        <a href="https://www.mim.gov.it/">Ministero dell'Istruzione e del Merito</a>
        <div class="d-flex align-items-center gap-3">
            @if ($u)
                @if ($u->gestisceSito())<a href="{{ route('gestione-sito.index') }}">Gestisci<span class="visually-hidden"> il sito</span></a>@endif
                <a class="sito-accedi" href="{{ route('home') }}"><span>Registro</span><x-sito.icona nome="user" /></a>
            @else<a class="sito-accedi" href="{{ route('login') }}" data-bs-toggle="modal" data-bs-target="#accesso" data-element="personal-area-login"><span>Accedi</span><x-sito.icona nome="user" /></a>@endif
        </div>
    </div></div>
    <div class="sito-centro"><div class="container">
        <button class="sito-apri" type="button" aria-expanded="false" aria-controls="menu-sito" data-apri-menu><x-sito.icona nome="burger" /><span class="visually-hidden">Apri il menu</span></button>
        <a class="sito-marchio" href="{{ $u ? route('sito.home') : url('/') }}"><img src="{{ $logo ?: asset('img/emblema.png') }}" alt=""><span>@if ($scuola['tipo'])<span class="riga">{{ $scuola['tipo'] }}</span>@endif<strong>{{ $scuola['nome'] }}</strong>@if ($scuola['citta'])<span class="riga">{{ $scuola['citta'] }}</span>@endif</span></a>
        <div class="sito-strumenti">
            <button type="button" class="sito-cerca" data-bs-toggle="modal" data-bs-target="#cerca-sito" data-element="search-modal-button"><span>Cerca</span><x-sito.icona nome="search" /></button>
            @if ($sociali)<ul class="sito-sociali" aria-label="Seguici su"><li aria-hidden="true">Seguici su</li>@foreach ($sociali as $n => $url)<li><a href="{{ $url }}" rel="noopener">@include('sito.parti.sociale', ['n' => $n])</a></li>@endforeach</ul>@endif
        </div>
    </div></div>
    <nav class="sito-menu" id="menu-sito" aria-label="Principale" data-element="menu"><div class="container">
        <button class="sito-chiudi" type="button" data-chiudi-menu><x-sito.icona nome="close" /><span>Chiudi</span></button>
        <ul>
            @foreach ($menu as $v)
                <li @class(['voce', 'voce-'.$v->chiave => $v->chiave])>
                    @if ($v->voci->isNotEmpty())
                        <button type="button" aria-expanded="false" aria-controls="voci-{{ $v->id }}" @if ($sezione && $sezione === $v->chiave) aria-current="true" @endif>{{ $v->nome }}<x-sito.icona nome="expand" /></button>
                        <div class="sito-tendina" id="voci-{{ $v->id }}"><ul @if (isset($attributi[$v->chiave])) data-element="{{ $attributi[$v->chiave] }}" @endif>
                            @if ($v->url)<li><a href="{{ $v->destinazione }}" data-element="overview"><strong>Panoramica</strong></a></li>@endif
                            @foreach ($v->voci as $x)<li><a href="{{ $x->destinazione }}" @if ($x->destinazione === url()->current()) aria-current="page" @endif>{{ $x->nome }}</a></li>@endforeach
                        </ul></div>
                    @elseif ($v->url || $v->contenuto_id)<a href="{{ $v->destinazione }}">{{ $v->nome }}</a>@endif
                </li>
            @endforeach
        </ul>
        <ul class="sito-argomenti">@foreach ($argomentiMenu as $a)<li><a href="{{ $a->url }}">{{ $a->nome }}</a></li>@endforeach<li><a href="{{ route('sito.argomenti') }}" data-element="all-topics">Tutti gli argomenti</a></li></ul>
    </div></nav>
</header>
<main id="contenuto">
    @if (session('esito') || session('ok') || ($errors->any() && ! $erroreAccesso))<div class="container pt-3"><x-messaggi /></div>@endif
    @if ($titolo && ! $intera)
        <div class="container"><nav class="breadcrumb-container" aria-label="Percorso di navigazione"><ol class="breadcrumb" data-element="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ $u ? route('sito.home') : url('/') }}">Home</a><span class="separator">/</span></li>
            @if ($nomeSezione && $nomeSezione[0] !== $titolo)<li class="breadcrumb-item"><a href="{{ url($nomeSezione[1]) }}">{{ $nomeSezione[0] }}</a><span class="separator">/</span></li>@endif
            @foreach ($percorso as $n => $url)<li class="breadcrumb-item"><a href="{{ $url }}">{{ $n }}</a><span class="separator">/</span></li>@endforeach
            <li class="breadcrumb-item active" aria-current="page">{{ $titolo }}</li>
        </ol></nav></div>
    @endif
    {{ $slot }}
    @if ($aggiornata && impostazione('sito_mostra_data', '1') === '1')<div class="container"><p class="sito-aggiornata" data-element="metadata">Ultimo aggiornamento: {{ $aggiornata->locale('it')->translatedFormat('j F Y') }}</p></div>@endif
</main>
<footer id="piede" class="sito-piede non-stampare"><div class="container">
    <div class="sito-piede-alto"><img class="repubblica" src="{{ asset('img/emblema-bianco.png') }}" alt="Repubblica Italiana">@if (impostazione('sito_europa') === '1')<div class="europa"><img src="{{ asset('img/europa.svg') }}" alt="" width="66" height="44"><span>Finanziato dall'Unione europea<br><small>NextGenerationEU</small></span></div>@endif
        <a class="sito-marchio" href="{{ $u ? route('sito.home') : url('/') }}">@if ($logo)<img src="{{ $logo }}" alt="">@endif<span>@if ($scuola['tipo'])<span class="riga">{{ $scuola['tipo'] }}</span>@endif<strong>{{ $scuola['nome'] }}</strong>@if ($scuola['citta'])<span class="riga">{{ $scuola['citta'] }}</span>@endif</span></a></div>
    <div class="sito-colonne">
        <div><h2>Collegamenti esterni</h2><ul>@foreach ($sito->esterni() as $n => $url)<li><a href="{{ $url }}">{{ $n }}</a></li>@endforeach</ul></div>
        @foreach ($menu->whereNotNull('chiave') as $v)<div><h2>{{ $v->nome }}</h2><ul>@if ($v->url)<li><a href="{{ $v->destinazione }}">Panoramica<span class="visually-hidden"> di {{ $v->nome }}</span></a></li>@endif @foreach ($v->voci as $x)<li><a href="{{ $x->destinazione }}">{{ $x->nome }}</a></li>@endforeach</ul></div>@endforeach
    </div>
    <ul class="sito-legali">
        @foreach (\App\Models\Sito\Contatto::visibili()->where('nel_piede', true)->get() as $x)<li><a href="{{ $x->indirizzo() }}">{{ $x->titolo }}</a></li>@endforeach
        @if ($note?->inLinea())<li><a href="{{ $note->url }}" data-element="legal-notes">Note legali</a></li>@endif
        <li><a href="{{ route('sito.trasparenza') }}">Amministrazione trasparente</a></li><li><a href="{{ route('sito.albo') }}">Albo online</a></li>
        @if ($privacy?->inLinea())<li><a href="{{ $privacy->url }}" data-element="privacy-policy-link">Privacy policy</a></li>@endif
        <li><a href="{{ route('sito.dati') }}">Dati aperti</a></li>
        @if ($x = impostazione('sito_accessibilita'))<li><a href="{{ $x }}" data-element="accessibility-link">Dichiarazione di accessibilità</a></li>@endif
        @if ($x = impostazione('sito_obiettivi'))<li><a href="{{ $x }}">Obiettivi di accessibilità</a></li>@endif
        <li><a href="{{ route('sito.accessibilita') }}">Segnala un problema di accessibilità</a></li>
        @if ($x = impostazione('sito_whistleblowing'))<li><a href="{{ $x }}">Segnalazione di illeciti</a></li>@endif
        @if (config('sito.sorgente'))<li><a href="{{ config('sito.sorgente') }}">Codice sorgente (AGPL v3)</a></li>@endif
    </ul>
    <p class="sito-recapiti">{{ $scuola['nome'] }}@foreach (['istituto_indirizzo', 'istituto_comune'] as $k)@if (impostazione($k)), {{ impostazione($k) }}@endif @endforeach
        @if ($x = impostazione('istituto_telefono'))<br>Telefono <a href="{{ $tel($x) }}">{{ $x }}</a>@endif @if ($x = impostazione('istituto_email')) - Email <a href="mailto:{{ $x }}">{{ $x }}</a>@endif @if ($x = impostazione('istituto_pec')) - PEC <a href="mailto:{{ $x }}">{{ $x }}</a>@endif
        <br>@foreach (['Codice meccanografico' => 'istituto_codice', 'Codice fiscale' => 'istituto_cf', 'Codice IPA' => 'protocollo_ipa', 'Codice univoco (CUF)' => 'sito_cuf'] as $n => $k)@if (impostazione($k))<span>{{ $n }}: {{ impostazione($k) }}</span> @endif @endforeach
        @if (impostazione('sito_testo_piede'))<br>{{ impostazione('sito_testo_piede') }}@endif</p>
</div></footer>
<div class="modal fade" id="cerca-sito" tabindex="-1" aria-labelledby="cerca-sito-titolo" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5" id="cerca-sito-titolo">Cerca nel sito</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"><x-sito.icona nome="close" /></button></div>
    <div class="modal-body pb-4"><form action="{{ route('sito.ricerca') }}" role="search"><label class="visually-hidden" for="q-sito">Che cosa cerchi?</label><div class="d-flex gap-2"><input class="form-control" type="search" id="q-sito" name="q" placeholder="Che cosa cerchi?" required minlength="2" maxlength="100" data-element="search-modal-input"><button class="btn btn-primary" data-element="search-submit">Cerca</button></div></form></div></div></div></div>
@if (! $u)
<div class="modal fade" id="accesso" tabindex="-1" aria-labelledby="accesso-titolo" aria-hidden="true" @if ($erroreAccesso) data-apri @endif><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5" id="accesso-titolo">Accedi al registro elettronico</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"><x-sito.icona nome="close" /></button></div>
    <div class="modal-body pb-4">@if ($erroreAccesso)<div class="alert alert-danger" role="alert">{{ $errors->first('username') }}</div>@endif
        <x-accesso id="m" /></div></div></div></div>
@endif
<script>window.__PUBLIC_PATH__ = @json(asset('themes/bootstrap-italia/fonts'));</script>
<script src="{{ asset('themes/bootstrap-italia/js/bootstrap-italia.bundle.min.js') }}"></script>
<script>window.bootstrap?.loadFonts?.(window.__PUBLIC_PATH__);</script>
<script src="{{ risorsa('js/sito.js') }}"></script>
{{ $script ?? '' }}
</body>
</html>
