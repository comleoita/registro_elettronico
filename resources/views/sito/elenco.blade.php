@php($t = config('sito.tipi')[$tipo])
<x-sito.pagina :titolo="$t['plurale']" :sezione="$t['sezione']">
    <x-sito.testata :titolo="$t['plurale']" />
    <div class="container py-4">
        <form class="sito-filtri" role="search"><label for="q">Cerca</label><input class="form-control" type="search" id="q" name="q" value="{{ $q }}">@if ($categoria)<input type="hidden" name="categoria" value="{{ $categoria }}">@endif<button class="btn btn-primary btn-sm">Cerca</button></form>
        @if (count($categorie) > 1)<ul class="sito-chip mb-4"><li><a href="{{ url()->current() }}" @if (! $categoria) aria-current="true" @endif>Tutti</a></li>@foreach ($categorie as $x)<li><a href="{{ url()->current() }}?{{ http_build_query(['categoria' => $x]) }}" @if ($categoria === $x) aria-current="true" @endif>{{ $x }}</a></li>@endforeach</ul>@endif
        @if ($elenco->isEmpty() && $attivita->isEmpty())<p>{{ $q !== '' ? 'Nessun risultato.' : 'Non c\'è ancora nulla da mostrare.' }}</p>@endif
        <div class="sito-griglia" @if ($tipo === 'struttura') data-element="structures" @elseif ($tipo === 'luogo') data-element="places" @endif>@foreach ($elenco as $c)<x-sito.carta :c="$c" livello="h2" />@endforeach @if ($elenco->onFirstPage())@foreach ($attivita as $a)@include('sito.parti.attivita')@endforeach @endif</div>
        <div class="mt-4" data-element="pager-link">{{ $elenco->links('pagine') }}</div>
    </div>
</x-sito.pagina>
