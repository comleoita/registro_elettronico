@php($q1 = $storico ? ['storico' => 1] : [])
<x-sito.pagina titolo="Albo online" sezione="novita" privata><x-sito.testata titolo="Albo online" :testo="$storico ? 'Atti non più in pubblicazione: li vede solo il personale.' : 'Gli atti che la scuola pubblica con valore di pubblicità legale.'">@if (auth()->user()?->personale())<a href="{{ route('sito.albo', $storico ? [] : ['storico' => 1]) }}">{{ $storico ? 'Torna agli atti in pubblicazione' : 'Atti scaduti' }}</a>@endif</x-sito.testata>
<div class="container py-4"><div class="row">
    <nav class="col-lg-3 atti-categorie" aria-labelledby="categorie"><h2 id="categorie">Categorie</h2><ul>
        <li><a href="{{ route('sito.albo', $q1) }}" @if (! $voce) aria-current="page" @endif><span>Tutte</span><span class="conto">{{ $conteggi->sum() }}</span></a></li>
        @foreach (config('sito.albo') as $c)<li><a href="{{ route('sito.albo', $q1 + ['tipologia' => $c]) }}" @if ($voce === $c) aria-current="page" @endif><span>{{ $c }}</span><span class="conto">{{ $conteggi[$c] ?? 0 }}</span></a></li>@endforeach
    </ul></nav>
    <div class="col-lg-9">@include('sito.parti.atti', ['azione' => route('sito.albo'), 'tipologie' => config('sito.albo')])<p class="small mt-3">Alla scadenza gli atti non sono più consultabili dal pubblico.</p></div>
</div></div></x-sito.pagina>
