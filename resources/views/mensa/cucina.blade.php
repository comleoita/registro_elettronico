<x-layout titolo="Foglio per la cucina" :percorso="['Mensa' => route('mensa.index')]">
    <x-slot:azioni><x-esporta rotta="mensa.cucina.esporta" /> </x-slot:azioni>
    <form class="row align-items-end"><x-campo nome="data" etichetta="Giorno" tipo="date" :valore="$data" col="col-8 col-md-3" data-invia /><div class="col-4 col-md-2 mb-4"><button class="btn btn-outline-primary btn-sm">Vai</button></div></form>
    @if ($piatto)<p>Menu del giorno: {{ str_replace("\n", ', ', $piatto->piatti) }}@if ($piatto->allergeni) <span class="text-secondary">(allergeni: {{ $piatto->nomi_allergeni }})</span>@endif</p>@endif
    <div class="numeri">
        <div><strong>{{ $righe->sum('pasti') }}</strong>Pasti da preparare</div>
        <div><strong>{{ $righe->sum(fn ($r) => count($r->sanitarie) + array_sum($r->altre)) }}</strong>Diete</div>
        <div><strong>{{ $righe->sum('da_casa') }}</strong>Pasti da casa</div>
        <div><strong>{{ $righe->sum('adulti') }}</strong>Adulti</div>
    </div>
    @if ($righe->isEmpty())<p>Nessun pasto per questo giorno.</p>@endif
    @foreach ($righe->groupBy(fn ($r) => $r->classe->sede ?? '') as $sede => $gruppo)
        <x-scheda :titolo="($sede ?: 'Scuola').': '.$gruppo->sum('pasti').' pasti'">
            <x-tabella :colonne="['Turno', 'Classe', 'Pasti', 'Da casa', 'Adulti', 'Diete']">
                @foreach ($gruppo as $r)
                    <tr><td>{{ $r->turno?->nome }} {{ $mensa->oraPasto($r->turno) }}</td><td>{{ $r->classe->nome }}@if (! $r->confermata)<br><span class="stato mensa-attesa">Previsione</span>@endif</td><td>{{ $r->pasti }}</td><td>{{ $r->da_casa }}</td><td>{{ $r->adulti }}</td>
                        <td>@foreach ($r->sanitarie as $d)<div><strong>{{ $d['chi'] }}</strong> {{ $d['indicazione'] }}</div>@endforeach @foreach ($r->altre as $testo => $n)<div>{{ $n }} {{ $testo }}</div>@endforeach</td></tr>
                @endforeach
            </x-tabella>
        </x-scheda>
    @endforeach
    <p class="small text-secondary">Il foglio riporta il nome (con l'iniziale del cognome) solo per le diete di salute, per consegnare il piatto giusto. Le altre diete sono contate per classe.</p>
</x-layout>
