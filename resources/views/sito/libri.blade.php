<x-sito.pagina titolo="Libri di testo" sezione="didattica"><x-sito.testata titolo="Libri di testo" testo="Gli elenchi di ogni classe, con prezzi e spesa complessiva." /><div class="container py-4">
    @if ($elenchi->isEmpty())<p>Gli elenchi non sono ancora stati pubblicati.</p>@else
    <form class="sito-filtri"><label for="classe">Classe e anno scolastico</label><select class="form-select form-control" id="classe" name="classe">@foreach ($elenchi->groupBy('anno_scolastico') as $anno => $gruppo)<optgroup label="{{ $anno }}">@foreach ($gruppo as $x)<option value="{{ $x->id }}" @selected($x->id === $e->id)>{{ $x->nome_completo }}</option>@endforeach</optgroup>@endforeach</select><button class="btn btn-primary btn-sm">Mostra</button></form>
    <h2 class="h4">{{ $e->nome_completo }}, {{ $e->anno_scolastico }}</h2>
    @foreach ($e->conti() as $c)<p>Spesa per i libri da acquistare{{ $c->gruppo ? ", {$c->gruppo}" : '' }}: <strong>{{ number_format($c->spesa, 2, ',', '.') }} €</strong></p>@endforeach
    <p><a class="btn btn-outline-primary btn-sm" href="{{ route('sito.libri.pdf', $e) }}">Scarica l'elenco in PDF</a></p>
    @include('libri.libri', ['righe' => $e->adozioni->sortBy('consigliato'), 'u' => null]) @include('libri.fonte', ['libri' => $e->adozioni->pluck('libro')])@endif
</div></x-sito.pagina>
