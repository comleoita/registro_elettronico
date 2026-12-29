<x-layout titolo="Chiedi materiale" :percorso="['Materiale e beni' => route('magazzino.mie')]">
    @if ($articoli->isEmpty())<p>Nel catalogo non c'è ancora materiale da chiedere.</p>@else
    <form method="post" action="{{ route('magazzino.richieste.store') }}">@csrf
        <x-scheda titolo="Che cosa ti serve">
            <label class="active" for="filtra-materiale">Cerca nell'elenco</label><input type="search" class="form-control mb-3" id="filtra-materiale" data-filtra="#catalogo" autocomplete="off">
            <ul class="magazzino-catalogo" id="catalogo">
                @foreach ($articoli as $a)<li data-nome="{{ mb_strtolower($a->nome.' '.$a->categoria) }}"><label for="q-{{ $a->id }}">{{ $a->nome }}<small>{{ implode(', ', array_filter([$a->categoria, $a->unita])) }}{{ $a->giacenza > 0 ? '' : ' - al momento esaurito' }}</small></label><input class="form-control" type="number" inputmode="numeric" min="0" max="1000" step="1" id="q-{{ $a->id }}" name="quantita[{{ $a->id }}]" value="{{ old('quantita.'.$a->id) }}" placeholder="0"></li>@endforeach
            </ul>
        </x-scheda>
        <x-scheda titolo="Per chi"><div class="row">
            <x-scelta nome="classe_id" etichetta="Classe" :opzioni="$classi" vuoto="Nessuna in particolare" /><x-scelta nome="aula_id" etichetta="Aula o laboratorio" :opzioni="$aule" vuoto="Nessuno in particolare" />
            <x-area nome="note" etichetta="Note" righe="2" maxlength="500" />
        </div></x-scheda>
        <button class="btn btn-primary">Invia la richiesta</button>
    </form>@endif
</x-layout>
