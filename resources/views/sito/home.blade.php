@php($s = app(\App\Services\Sito::class)->scuola())
@php($conTitolo = $aree->first()?->tipo === 'copertina')
<x-sito.pagina :descrizione="$s['motto'] ?: 'Sito istituzionale di '.$s['nome']">
    @foreach ($avvisi as $a)<div class="sito-avviso {{ $a->colore }}"><div class="container">@if ($a->url)<a href="{{ $a->url }}">{{ $a->testo }}</a>@else{{ $a->testo }}@endif</div></div>@endforeach
    @if ($anteprima)<div class="container"><p class="sito-nascosto">Anteprima con i riquadri nascosti. <a href="{{ route('gestione-sito.aree') }}">Torna alla gestione</a></p></div>@endif
    @if (! $conTitolo)<h1 class="visually-hidden">{{ $s['nome'] }}</h1>@endif
    @include('sito.parti.aree', ['principale' => $conTitolo])
    @include('sito.contatti.blocco', ['moduli' => \App\Models\Sito\Contatto::visibili()->where('in_home', true)->get()])
</x-sito.pagina>
