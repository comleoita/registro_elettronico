@use('App\Models\Inventario\Discarico')
<x-layout titolo="Discarichi" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index')]">
    <x-slot:azioni>@can('tiene-inventario')<a class="btn btn-primary btn-sm" href="{{ route('magazzino.inventario.discarichi.nuovo') }}">Nuovo discarico</a>@endcan </x-slot:azioni>
    <p>Un bene esce dall'inventario solo con il provvedimento del dirigente.</p>
    <x-tabella :colonne="['Provvedimento', 'Causa', 'Beni', 'Stato']" vuoto="Nessun discarico.">
        @foreach ($discarichi as $d)<tr><td><a href="{{ route('magazzino.inventario.discarichi.show', $d) }}">{{ $d->emesso() ? 'N. '.$d->numero.' del '.$d->data->format('d/m/Y') : 'Bozza '.$d->id }}</a></td><td>{{ Discarico::CAUSE[$d->causa] }}</td><td>{{ $d->righe_count }}</td><td>{{ $d->emesso() ? 'Emesso' : 'In preparazione' }} @include('protocollo.inriga', ['di' => $d])</td></tr>@endforeach
    </x-tabella>{{ $discarichi->links('pagine') }}
</x-layout>
