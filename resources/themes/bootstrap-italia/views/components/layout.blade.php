@props(['titolo' => 'Registro elettronico', 'percorso' => []])
@php
    $u = auth()->user();
    $limitato = $u && \App\Http\Middleware\ControllaUtente::daCompletare($u);
    $iconaPagina = $u && ! request()->routeIs('home') ? \App\Support\Icone::pagina() : null;
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $titolo }} - {{ impostazione('istituto_nome', 'Registro elettronico') }}</title>
    @foreach ($temi->dati()['css'] as $css)
        <link rel="stylesheet" href="{{ $temi->asset($css) }}">
    @endforeach
    <link rel="stylesheet" href="{{ risorsa('css/registro.css') }}">
    <link rel="stylesheet" href="{{ $temi->asset('css/istituzionale.css') }}">
</head>
<body @class(['istituzionale', 'ospite' => ! $u])>
<div class="skiplinks">
    <a class="visually-hidden-focusable" href="#contenuto">Vai al contenuto principale</a>
</div>
<header class="testa non-stampare">
    <div class="container-xxl px-lg-4 testa-riga">
        <a class="testa-scuola" href="{{ route('home') }}">
            @if ($logo = logo_scuola())<img class="testa-logo" src="{{ $logo }}" alt="">@else<x-icona nome="pa" classe="icon-white" />@endif
            <span><strong>{{ impostazione('istituto_nome', 'Registro elettronico') }}</strong><small>Registro elettronico{{ anno_corrente() ? ' '.anno_corrente()->nome : '' }}</small></span>
        </a>
        @if ($u && ! $limitato)
            <x-menu :utente="$u" />
        @endif
        @if ($u)
            <div class="testa-strumenti">
                @if (! $limitato)
                    <button class="testa-voce" type="button" data-bs-toggle="modal" data-bs-target="#cerca" title="Cerca (Ctrl+K)"><x-icona nome="search" classe="icon-sm icon-white" /><span class="visually-hidden">Cerca</span></button>
                @endif
                @if (! $limitato)<x-campanella />@endif
                <div class="dropdown">
                    <button class="testa-voce" type="button" data-bs-toggle="dropdown" aria-expanded="false"><x-icona nome="user" classe="icon-sm icon-white" /><span class="testa-nome">{{ $u->nome }}</span><span class="visually-hidden">, apri il menu personale</span></button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <div class="px-4 pt-3 small text-secondary"><strong>{{ $u->nominativo }}</strong><br>{{ $u->ruolo->etichetta() }}<br>{{ $u->username }}</div>
                        <div class="link-list-wrapper"><ul class="link-list">
                            <li><a class="dropdown-item list-item" href="{{ route($limitato ? 'password.modifica' : 'profilo.show') }}"><span>{{ $limitato ? 'Cambia password' : 'Il tuo profilo' }}</span></a></li>
                            @if (! $limitato && $u->altriProfili()->isNotEmpty())<li><a class="dropdown-item list-item" href="{{ route('accesso.profili') }}"><span>Cambia profilo</span></a></li>@endif
                            @if (! $limitato && $u->altriProfili()->isNotEmpty())<li><a class="dropdown-item list-item" href="{{ route('accesso.profili') }}"><span>Cambia profilo</span></a></li>@endif
                            <li><form method="post" action="{{ route('logout') }}">@csrf<button class="dropdown-item list-item border-0 bg-transparent w-100 text-start"><span>Esci</span></button></form></li>
                        </ul></div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</header>
<main id="contenuto" class="container-xxl px-lg-4 py-4">
    @if ($percorso)
        <nav class="breadcrumb-container" aria-label="Percorso di navigazione">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a><span class="separator">/</span></li>
                @foreach ($percorso as $nome => $url)
                    <li class="breadcrumb-item"><a href="{{ $url }}">{{ $nome }}</a><span class="separator">/</span></li>
                @endforeach
                <li class="breadcrumb-item active" aria-current="page">{{ $titolo }}</li>
            </ol>
        </nav>
    @endif
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <h1 class="h2 mb-0">@if ($iconaPagina)<x-icona :nome="$iconaPagina" classe="icon-primary icona-titolo" />@endif{{ $titolo }}</h1>
        @isset($azioni)<div class="d-flex flex-wrap gap-2 non-stampare">{{ $azioni }}</div>@endisset
    </div>
    <x-messaggi />
    @if ($u && request()->routeIs('home'))
        <nav aria-label="Azioni rapide"><ul class="scorciatoie">
            @foreach (\App\Support\VociMenu::scorciatoie($u) as $v)
                <li><a href="{{ $v['url'] }}"><x-icona :nome="\App\Support\Icone::per($v['nome'], $v['icona'])" classe="icon-primary" /><strong>{{ $v['nome'] }}</strong><span>{{ $v['descrizione'] }}</span></a></li>
            @endforeach
        </ul></nav>
    @endif
    {{ $slot }}
</main>
@stack('finestre')
@if ($u && ! $limitato)<x-cerca :utente="$u" />@endif
<footer class="it-footer">
    <div class="it-footer-small-prints clearfix">
        <div class="container-xxl px-lg-4 py-3 small text-white">
            {{ impostazione('istituto_nome', 'Registro elettronico') }}
            @if (impostazione('istituto_codice')) - Cod. mecc. {{ impostazione('istituto_codice') }}@endif
            @if (impostazione('istituto_email')) - {{ impostazione('istituto_email') }}@endif
            <x-piede-note />
        </div>
    </div>
</footer>
<script>window.__PUBLIC_PATH__ = @json(rtrim(strtok($temi->asset('fonts'), '?'), '/'));</script>
@foreach ($temi->dati()['js'] as $js)
    <script src="{{ $temi->asset($js) }}"></script>
@endforeach
<script>window.bootstrap?.loadFonts?.(window.__PUBLIC_PATH__);</script>
<script src="{{ risorsa('js/registro.js') }}"></script>
<script src="{{ risorsa('js/cerca.js') }}"></script>
</body>
</html>
