@php
    $errate = collect($righe)->filter(fn ($r) => $r['_errori'])->count();
    $buone = count($righe) - $errate;
@endphp
<x-layout titolo="Anteprima dell'importazione" :percorso="['Importazione' => route('importazione.form', $tipo)]">
    <div class="numeri">
        <div><strong>{{ $buone }}</strong>Righe importabili</div>
        <div><strong>{{ collect($righe)->filter(fn ($r) => $r['_esiste'] && ! $r['_errori'])->count() }}</strong>di cui aggiornamenti</div>
        <div><strong>{{ $errate }}</strong>Righe scartate</div>
    </div>
    @if ($ignorate)<p>Colonne non riconosciute, ignorate: {{ implode(', ', $ignorate) }}.</p>@endif
    <div class="d-flex gap-2 mb-4">
        @if ($buone)<x-azione :url="route('importazione.conferma', $tipo)" classe="btn btn-primary">Importa {{ $buone }} righe</x-azione>@endif
        <a class="btn btn-outline-primary" href="{{ route('importazione.form', $tipo) }}">Carica un altro file</a>
    </div>
    <x-tabella :colonne="array_merge(['Riga', 'Esito'], array_map(fn ($c) => $etichette[$c][0], $campi))" class="table-sm">
        @foreach (array_slice(collect($righe)->sortByDesc(fn ($r) => count($r['_errori']) * 100 + count($r['_avvisi'] ?? []))->all(), 0, 300) as $r)
            <tr><td>{{ $r['_riga'] }}</td><td>@if ($r['_errori'])<span class="insufficiente">{{ implode('; ', $r['_errori']) }}</span>@else{{ $r['_esiste'] ? 'Aggiorna' : 'Crea' }}@foreach ($r['_avvisi'] ?? [] as $a)<br><strong>Da controllare:</strong> {{ $a }}@endforeach @endif</td>@foreach ($campi as $c)<td>{{ $r[$c] ?? '' }}</td>@endforeach</tr>
        @endforeach
    </x-tabella>
    @if (count($righe) > 300)<p class="text-secondary">Sono mostrate le prime 300 righe, a partire da quelle con errori o da controllare.</p>@endif
</x-layout>
