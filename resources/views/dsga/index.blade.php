@use('App\Services\UfficioDsga')
<x-layout titolo="Ufficio del DSGA">
    <p>{{ $nome ? "Direttore dei servizi generali e amministrativi: $nome." : 'Non c\'è ancora un\'utenza con il ruolo di DSGA.' }} @if (! $nome && auth()->user()->dirigenza())<a href="{{ route('utenti.index') }}">Creala in Utenze e credenziali</a>@endif</p>
    <x-scheda titolo="Scadenze" id="scadenze">
        <x-slot:azioni>@if ($gestisce)<button type="button" class="btn btn-primary btn-sm" data-modale="#modale-scadenza" data-dati="{{ json_encode(['titolo' => 'Nuova scadenza', 'campi' => ['id' => '', 'chiave' => '', 'anno' => '', 'titolo' => '', 'scadenza' => '', 'note' => '']]) }}">Aggiungi</button>@endif </x-slot:azioni>
        <p class="small text-secondary">Le date di legge possono essere spostate ogni anno dal Ministero: in quel caso cambiale qui.</p>
        <x-tabella :colonne="['Entro il', 'Che cosa', '']" vuoto="Nessuna scadenza.">
            @foreach ($aperte as $s)
                <tr><td class="text-nowrap">{{ $s->scadenza->format('d/m/Y') }}@if ($s->scadenza->lt(today()))<br><span class="badge bg-danger">scaduta</span>@elseif ($s->scadenza->lte(today()->addDays(30)))<br><span class="badge bg-warning">vicina</span>@endif</td>
                    <td>{{ $s->titolo }}@if ($s->chiave)<br><small class="text-secondary">{{ UfficioDsga::DI_LEGGE[$s->chiave][2] }}</small>@endif @if ($s->note)<br><small>{{ $s->note }}</small>@endif</td>
                    <td>@if ($gestisce)<x-azione :url="route('dsga.fatta')" :dati="['id' => $s->id, 'chiave' => $s->chiave, 'anno' => $s->anno]">Fatta</x-azione>
                        <button type="button" class="btn btn-link btn-xs" data-modale="#modale-scadenza" data-dati="{{ json_encode(['titolo' => 'Modifica la scadenza', 'campi' => ['id' => $s->chiave ? '' : $s->id, 'chiave' => $s->chiave, 'anno' => $s->anno, 'titolo' => $s->titolo, 'scadenza' => $s->scadenza->format('Y-m-d'), 'note' => $s->note]]) }}">Modifica</button>
                        @if ($s->exists)<x-azione :url="route('dsga.elimina', $s)" metodo="delete" :conferma="$s->chiave ? 'Tornare alla data di legge?' : 'Eliminare la scadenza?'" classe="btn btn-link btn-xs">{{ $s->chiave ? 'Data di legge' : 'Elimina' }}</x-azione>@endif @endif</td></tr>
            @endforeach
        </x-tabella>
        @if ($fatte->isNotEmpty())<details><summary>Già fatte</summary><ul class="da-fare pt-3">@foreach ($fatte as $s)<li>{{ $s->titolo }}: {{ $s->fatto_il->format('d/m/Y') }}, {{ $s->fatto_da }} @if ($gestisce)<x-azione :url="route('dsga.fatta')" :dati="['id' => $s->id, 'chiave' => $s->chiave, 'anno' => $s->anno]" classe="btn btn-link btn-xs">Di nuovo da fare</x-azione>@endif</li>@endforeach</ul></details>@endif
    </x-scheda>
    <h2 class="h4">Che cosa fa il DSGA</h2>
    <div class="row">
        @foreach ($compiti as $c)<div class="col-md-6 mb-4"><section class="scheda h-100">
            <h3 class="h5"><x-icona :nome="$c['icona']" classe="icon-sm icon-primary" /> {{ $c['titolo'] }}</h3>
            <p>{{ $c['testo'] }}</p>
            @if ($c['avvisi'])<p><strong>{{ implode('. ', $c['avvisi']) }}.</strong></p>@endif
            @if ($c['voci'])<p class="d-flex flex-wrap gap-3">@foreach ($c['voci'] as $n => $url)<a href="{{ $url }}">{{ $n }}</a>@endforeach</p>@endif
            <p class="small text-secondary mb-0">{{ $c['norma'] }}</p>
        </section></div>@endforeach
    </div>
    @if ($gestisce)<x-modale id="modale-scadenza" titolo="Scadenza" :azione="route('dsga.salva')"><input type="hidden" name="id"><input type="hidden" name="chiave"><input type="hidden" name="anno">
        <x-campo nome="titolo" etichetta="Che cosa" maxlength="200" col="col-12" required /><x-campo nome="scadenza" etichetta="Entro il" tipo="date" col="col-md-6" required /><x-campo nome="note" etichetta="Note" maxlength="500" col="col-12" /></x-modale>@endif
</x-layout>
