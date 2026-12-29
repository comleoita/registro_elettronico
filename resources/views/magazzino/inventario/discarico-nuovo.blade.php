@use('App\Models\Inventario\Discarico')
@use('App\Services\Magazzino')
<x-layout titolo="Nuovo discarico" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index'), 'Discarichi' => route('magazzino.inventario.discarichi.index')]">
    <form class="row align-items-end"><x-campo nome="q" etichetta="Numero d'inventario o nome" :valore="request('q')" col="col-md-5" /><x-scelta nome="registro" etichetta="Inventario" :opzioni="$registri" :valore="request('registro')" vuoto="Tutti" col="col-md-4" data-invia />
        @foreach ($scelti as $b)<input type="hidden" name="beni[]" value="{{ $b->id }}">@endforeach<div class="col-md-3 mb-4"><button class="btn btn-outline-primary btn-sm">Cerca</button></div></form>
    <form method="post" action="{{ route('magazzino.inventario.discarichi.store') }}">@csrf
        <x-scheda titolo="Beni da scaricare">
            <x-tabella :colonne="['N.', 'Bene', 'Inventario', 'Valore']" vuoto="Nessun bene trovato.">
                @foreach ($scelti->concat($altri->take(100)) as $b)<tr><td><x-spunta nome="beni[]" :val="$b->id" :etichetta="(string) $b->numero_inventario" :valore="$scelti->contains('id', $b->id)" col="text-nowrap" /></td><td>{{ $b->nome }}<br><small class="text-secondary">{{ $b->dove }}</small></td><td>{{ $b->registro->nome }}</td><td class="text-nowrap">{{ Magazzino::euro($b->valore) }}</td></tr>@endforeach
            </x-tabella>
            @if ($altri->count() > 100)<p class="small text-secondary">Sono mostrati i primi 100 beni: restringi la ricerca.</p>@endif
        </x-scheda>
        <div class="row align-items-end"><x-scelta nome="causa" etichetta="Perché escono dall'inventario" :opzioni="Discarico::CAUSE" valore="inservibile" required /><div class="col-md-6 mb-4"><button class="btn btn-primary btn-sm">Prepara la bozza</button></div></div>
    </form>
</x-layout>
