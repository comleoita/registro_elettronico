<x-layout titolo="Pasti del mese" :percorso="['Mensa' => route('mensa.index')]">
    <x-slot:azioni><x-esporta rotta="mensa.conteggi.esporta" /> </x-slot:azioni>
    <form class="row align-items-end"><x-campo nome="mese" etichetta="Mese" tipo="month" :valore="$mese->format('Y-m')" col="col-8 col-md-3" data-invia /><div class="col-4 col-md-2 mb-4"><button class="btn btn-outline-primary btn-sm">Vai</button></div></form>
    <p class="text-secondary">Sono solo conteggi da passare al Comune o al gestore: il registro non riscuote pagamenti.</p>
    @if ($mancanti)<div class="alert alert-warning" role="status">Giorni senza presenze confermate, quindi non contati: {{ implode(', ', $mancanti) }}.</div>@endif
    <x-scheda>
        <x-tabella :colonne="['Alunno', 'Classe', 'Pasti', 'Da casa', 'Prezzo', 'Totale']" vuoto="Nessun pasto confermato nel mese.">
            @foreach ($righe as $r)
                <tr><td><a href="{{ route('mensa.alunno', [$r->alunno, 'mese' => $mese->format('Y-m')]) }}">{{ $r->alunno->nominativo }}</a></td><td>{{ $r->classe?->nome }}</td><td>{{ $r->pasti }}</td><td>{{ $r->da_casa }}</td>
                    <td>{{ $r->prezzo === null ? '' : number_format($r->prezzo, 2, ',', '.') }}@if ($r->fascia)<br><small class="text-secondary">{{ $r->fascia }}</small>@endif</td><td>{{ $r->totale === null ? '' : number_format($r->totale, 2, ',', '.') }}</td></tr>
            @endforeach
        </x-tabella>
        <p class="mb-0"><strong>{{ $righe->sum('pasti') }}</strong> pasti in tutto{{ $righe->whereNotNull('totale')->isNotEmpty() ? ', '.number_format($righe->sum('totale'), 2, ',', '.').' euro' : '' }}.</p>
    </x-scheda>
</x-layout>
