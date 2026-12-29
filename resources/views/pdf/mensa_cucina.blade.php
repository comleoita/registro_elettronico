<x-pdf :titolo="$titolo">@include('pdf.testata')<h1>{{ $titolo }}</h1>
@if ($piatto)<p>Menu: {{ str_replace("\n", ', ', $piatto->piatti) }}{{ $piatto->allergeni ? ' (allergeni: '.$piatto->nomi_allergeni.')' : '' }}</p>@endif
@if ($righe->isEmpty())<p>Nessun pasto per questo giorno.</p>@else<p><strong>Pasti da preparare: {{ $righe->sum('pasti') }}</strong></p>@endif
@foreach ($righe->groupBy(fn ($r) => $r->classe->sede ?? '') as $sede => $gruppo)
    <h2>{{ $sede ?: 'Scuola' }}: {{ $gruppo->sum('pasti') }} pasti</h2>
    <table class="dati"><thead><tr><th>Turno</th><th>Classe</th><th class="c">Pasti</th><th class="c">Da casa</th><th class="c">Adulti</th><th style="width:40%">Diete</th></tr></thead><tbody>
        @foreach ($gruppo as $r)
            <tr><td>{{ $r->turno?->nome }} {{ $mensa->oraPasto($r->turno) }}</td><td>{{ $r->classe->nome }}{{ $r->confermata ? '' : ' (previsione)' }}</td><td class="c">{{ $r->pasti }}</td><td class="c">{{ $r->da_casa }}</td><td class="c">{{ $r->adulti }}</td>
                <td>@foreach ($r->sanitarie as $d)<div><strong>{{ $d['chi'] }}</strong> {{ $d['indicazione'] }}</div>@endforeach @foreach ($r->altre as $testo => $n)<div>{{ $n }} {{ $testo }}</div>@endforeach</td></tr>
        @endforeach
    </tbody></table>
@endforeach
</x-pdf>
