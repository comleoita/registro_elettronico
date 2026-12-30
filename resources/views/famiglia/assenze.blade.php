<x-famiglia :alunno="$alunno" :classe="$classe" :sezione="$sezione" :sezioni="$sezioni">
    @include('moduli.deroghe')
    <div class="numeri"><div><strong>{{ $frequenza['assenze'] }}</strong>Assenze</div><div><strong>{{ $frequenza['ritardi'] }}</strong>Ritardi</div><div><strong>{{ $frequenza['uscite'] }}</strong>Uscite anticipate</div><div><strong>{{ $frequenza['ore'] }}</strong>Ore perse ({{ \App\Support\Valutazione::numero($frequenza['percentuale'], 1) }}% del monte ore, massimo 25%)</div></div>
    <x-tabella :colonne="['Data', 'Evento', 'Giustificazione']" vuoto="Nessuna assenza.">
        @foreach ($eventi as $e)<tr><td>@giorno($e->data)</td><td>{{ etichetta('tipi_presenza', $e->tipo) }}{{ $e->ora ? (in_array($e->tipo, ['breve', 'ritardo'], true) ? ", ingresso alla {$e->ora}ª ora" : ", dopo la {$e->ora}ª ora") : '' }}</td>
            <td>@if ($e->giustificata()){{ $e->motivazione }} <small class="text-secondary">({{ $e->giustificatore ? $e->giustificatore->nominativo.', ' : '' }}@giorno($e->giustificata_il))</small>@elseif ($giustifica)<form method="post" action="{{ route('famiglia.giustifica', $e) }}" class="d-flex flex-wrap gap-2">@csrf<input class="form-control" style="max-width:18rem" name="motivazione" aria-label="Motivazione" placeholder="Motivazione" maxlength="255" required><button class="btn btn-primary btn-xs">Giustifica</button></form>@else<span class="insufficiente">Da giustificare</span>@endif</td></tr>@endforeach
    </x-tabella>
    @if ($singole->isNotEmpty())<x-scheda titolo="Singole ore di lezione"><ul class="da-fare">@foreach ($singole as $x)<li>@giorno($x->data), {{ $x->ora }}ª ora: {{ mb_strtolower(config('registro.stati_ora')[$x->stato]) }}</li>@endforeach</ul></x-scheda>@endif
</x-famiglia>
