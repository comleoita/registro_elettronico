<x-layout titolo="Planimetrie da stampare" :percorso="['Aule e spazi' => route('aule.index')]">
    <p>I fogli da appendere a inizio anno, con l'aula di ogni classe. Non sostituiscono le planimetrie di evacuazione, che prepara chi si occupa della sicurezza.</p>
    @if ($senza->isNotEmpty())<div class="alert alert-warning">Classi ancora senza aula: {{ $senza->take(12)->join(', ') }}{{ $senza->count() > 12 ? ' e altre '.($senza->count() - 12) : '' }}.</div>@endif
    <x-scheda titolo="Planimetrie">
        @if ($piani->isEmpty())<p class="mb-0">Prima serve il <a href="{{ route('aule.disegno') }}">disegno della scuola</a>.</p>
        @else<form action="{{ route('aule.stampe.piante') }}"><fieldset class="mb-3"><legend class="h6">Piani</legend>@foreach ($piani as $p)<x-spunta nome="piani[]" :etichetta="$p->nome_completo" :val="$p->id" valore="1" col="mb-1" />@endforeach</fieldset>
            <button class="btn btn-primary btn-sm" name="formato" value="a4">Scarica in A4</button> <button class="btn btn-outline-primary btn-sm" name="formato" value="a3">Scarica in A3</button></form>@endif
    </x-scheda>
    <x-scheda titolo="Elenco delle classi">@if ($classi)<p>Una riga per classe, con aula e piano.</p><a class="btn btn-primary btn-sm" href="{{ route('aule.stampe.elenco', ['formato' => 'a4']) }}">Scarica in A4</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('aule.stampe.elenco', ['formato' => 'a3']) }}">Scarica in A3</a>@else<p class="mb-0">Non ci sono classi in questo anno scolastico.</p>@endif</x-scheda>
</x-layout>
