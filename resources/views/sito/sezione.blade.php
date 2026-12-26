@php([$nome] = config('sito.sezioni')[$sezione])
@php($intro = ['scuola' => 'Chi siamo, dove siamo e come è organizzata la scuola.', 'servizi' => 'I servizi per famiglie, studenti e personale.', 'novita' => 'Notizie, circolari ed eventi della scuola.', 'didattica' => 'Percorsi di studio, progetti e orario delle lezioni.'][$sezione])
<x-sito.pagina :titolo="$nome" :sezione="$sezione" :descrizione="$intro">
    <div class="sito-apertura"><div class="container"><h1>{{ $sezione === 'scuola' ? 'La scuola' : $nome }}</h1><p class="lead">{{ $sezione === 'scuola' && ($m = app(\App\Services\Sito::class)->scuola()['motto']) ? $m : $intro }}</p>
        @if ($voce?->voci->isNotEmpty())<ul>@foreach ($voce->voci as $x)<li><a href="{{ $x->destinazione }}">{{ $x->nome }}</a></li>@endforeach</ul>@endif</div></div>
    @php($blocco = fn ($titolo, $lista, $url, $elemento = null) => $lista->isEmpty() ? '' : view('sito.parti.blocco', compact('titolo', 'lista', 'url', 'elemento'))->render())
    @if ($sezione === 'scuola')
        {!! $blocco('Organizzazione', $strutture, route('sito.elenco.struttura')) !!}{!! $blocco('I luoghi', $luoghi, route('sito.elenco.luogo'), 'school-locations') !!}{!! $blocco('Le carte della scuola', $documenti, route('sito.elenco.documento')) !!}
        @if ($numeri)<section class="sito-area chiara"><div class="container"><div class="sito-capo"><h2>I numeri della scuola</h2></div>@include('sito.parti.numeri')</div></section>@endif
    @elseif ($sezione === 'servizi')
        @foreach ($servizi->groupBy('categoria') as $g => $lista){!! $blocco($g === 'Tutti' ? 'Per tutti' : $g, $lista, null, 'service-link') !!}@endforeach
        {!! $blocco('Percorsi di studio', $percorsi, route('sito.elenco.percorso')) !!}
    @elseif ($sezione === 'novita')
        {!! $blocco('Le notizie', $notizie, route('sito.elenco.notizia')) !!}
        @if ($circolari->isNotEmpty())<section class="sito-area"><div class="container"><div class="sito-capo"><h2>Le circolari</h2><a href="{{ route('sito.circolari') }}">Vedi tutte<span class="visually-hidden"> le circolari</span></a></div><div class="sito-griglia">@foreach ($circolari as $c)<x-sito.circolare :c="$c" />@endforeach</div></div></section>@endif
        @if ($eventi->isNotEmpty())<section class="sito-area chiara"><div class="container"><div class="sito-capo"><h2>Prossimi eventi</h2><a href="{{ route('sito.eventi') }}">Vai al calendario</a></div>@include('sito.parti.eventi')</div></section>@endif
        @if ($notizie->isEmpty() && $circolari->isEmpty() && $eventi->isEmpty())<div class="container py-5"><p>Per ora non ci sono novità.</p></div>@endif
    @else
        {!! $blocco('Percorsi di studio', $percorsi, route('sito.elenco.percorso')) !!}{!! $blocco('I progetti delle classi', $progetti, route('sito.elenco.progetto')) !!}
        @if ($attivita->isNotEmpty())<section class="sito-area"><div class="container"><div class="sito-capo"><h2>Attività extrascolastiche</h2></div><div class="sito-griglia">@foreach ($attivita as $a)@include('sito.parti.attivita')@endforeach</div></div></section>@endif
        {!! $blocco('Le schede didattiche', $schede, route('sito.elenco.scheda')) !!}
    @endif
</x-sito.pagina>
