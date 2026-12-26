@props(['utente'])
@use('App\Support\VociMenu')
@use('App\Support\Icone')
<button class="testa-voce testa-apri" type="button" data-bs-toggle="collapse" data-bs-target="#menu" aria-controls="menu" aria-expanded="false"><x-icona nome="burger" classe="icon-sm icon-white" /><span>Menu</span></button>
<nav class="testa-menu collapse" id="menu" aria-label="Navigazione principale">
    <ul>
        @foreach (VociMenu::gruppi($utente) as $v)
            @if ($v['colonne'])
                <li class="dropdown">
                    <button type="button" @class(['testa-voce', 'attiva' => collect($v['colonne'])->flatMap(fn ($c) => array_values($c['voci']))->contains(VociMenu::attiva(...))]) data-bs-toggle="dropdown" aria-expanded="false">{{ $v['nome'] }}<x-icona nome="expand" classe="icon-xs icon-white" /></button>
                    <div class="dropdown-menu"><div class="testa-colonne">
                        @foreach ($v['colonne'] as $c)
                            <div>@if ($c['titolo'])<h2>{{ $c['titolo'] }}</h2>@endif
                                <ul>@foreach ($c['voci'] as $n => $url)<li><a href="{{ $url }}" @if (VociMenu::attiva($url)) aria-current="page" @endif><x-icona :nome="Icone::per($n)" classe="icon-primary icona-voce" />{{ $n }}</a></li>@endforeach</ul></div>
                        @endforeach
                    </div></div>
                </li>
            @else
                <li><a @class(['testa-voce', 'attiva' => VociMenu::attiva($v['url'])]) href="{{ $v['url'] }}">{{ $v['nome'] }}</a></li>
            @endif
        @endforeach
    </ul>
</nav>
