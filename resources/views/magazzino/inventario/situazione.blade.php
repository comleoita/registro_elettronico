@use('App\Services\Magazzino')
@use('App\Http\Controllers\Magazzino\InventarioController')
<x-layout titolo="Situazione patrimoniale" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index')]">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('magazzino.inventario.situazione.esporta', ['formato' => 'pdf', 'anno' => $anno]) }}">PDF</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.situazione.esporta', ['formato' => 'xlsx', 'anno' => $anno]) }}">Excel</a></x-slot:azioni>
    <form class="row align-items-end"><x-scelta nome="anno" etichetta="Anno (1 gennaio - 31 dicembre)" :opzioni="$anni" :valore="$anno" col="col-md-4" data-invia /></form>
    @foreach (['Beni della scuola' => [$scuola, $totale], 'Beni di altri enti (fuori dal totale)' => [$altrui, $totaleAltrui]] as $titolo => [$elenco, $somma])
        @if ($loop->first || $elenco->isNotEmpty())
            <x-scheda :titolo="$titolo"><x-tabella :colonne="['Inventario', 'Al 1° gennaio', 'Aumenti', 'Diminuzioni', 'Al 31 dicembre', 'Beni']">
                @foreach ($elenco as $s)<tr><td><a href="{{ route('magazzino.inventario.registro', $s['registro']) }}">{{ InventarioController::nomeRegistro($s['registro']) }}</a></td>@foreach (['inizio', 'aumenti', 'diminuzioni', 'fine'] as $k)<td class="text-nowrap">{{ Magazzino::euro($s[$k]) }}</td>@endforeach<td>{{ $s['beni'] }}</td></tr>@endforeach
                <tr class="fw-bold"><td>Totale</td>@foreach (['inizio', 'aumenti', 'diminuzioni', 'fine'] as $k)<td class="text-nowrap">{{ Magazzino::euro($somma[$k]) }}</td>@endforeach<td>{{ $somma['beni'] }}</td></tr>
            </x-tabella></x-scheda>
        @endif
    @endforeach
</x-layout>
