@use('App\Models\AccessoAtti')
<x-layout titolo="Accesso agli atti">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('accesso-atti.create') }}">Nuova richiesta</a> <x-esporta rotta="accesso-atti.esporta" />@can('dirigenza') <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-pubblica">Registro sul sito</button>@endcan </x-slot:azioni>
    @if ($allarmi->get('passata'))<div class="alert alert-danger" role="status">Richieste oltre il termine: {{ $allarmi['passata'] }}. <a href="{{ route('accesso-atti.index', ['vista' => 'aperte']) }}">Vedi quelle aperte</a></div>@endif
    @if ($allarmi->get('vicina'))<div class="alert alert-warning" role="status">Richieste che scadono entro {{ AccessoAtti::PREAVVISO }} giorni: {{ $allarmi['vicina'] }}.</div>@endif
    <form class="row align-items-end"><x-campo nome="q" etichetta="Richiedente, oggetto o numero" :valore="request('q')" col="col-md-4" /><x-scelta nome="tipo" etichetta="Tipo" :opzioni="AccessoAtti::TIPI_BREVI" :valore="request('tipo')" vuoto="Tutti" col="col-md-3" data-invia /><x-scelta nome="anno" etichetta="Anno" :opzioni="$anni" :valore="request('anno')" vuoto="Tutti" col="col-md-2" data-invia /><x-scelta nome="vista" etichetta="Mostra" :opzioni="['aperte' => 'Solo da decidere']" :valore="request('vista')" vuoto="Tutte" col="col-md-3" data-invia /></form>
    <x-tabella :colonne="['Numero', 'Richiesta', 'Arrivo', 'Scadenza', 'Stato']" vuoto="Nessuna richiesta.">
        @foreach ($richieste as $r)
            @php
                $scadenza = $r->prossimaScadenza();
                $allarme = $r->allarme();
            @endphp
            <tr><td><a href="{{ route('accesso-atti.show', $r) }}"><strong>{{ $r->codice }}</strong></a></td>
                <td>{{ $r->oggetto }}<br><small class="text-secondary">{{ $r->richiedente }}, {{ mb_strtolower(AccessoAtti::TIPI_BREVI[$r->tipo]) }}</small>@include('protocollo.inriga', ['di' => $r])</td>
                <td>{{ $r->arrivata_il->format('d/m/Y') }}</td>
                <td>@if ($scadenza){{ $scadenza->format('d/m/Y') }}@if ($allarme)<br><span class="badge {{ $allarme === 'passata' ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $allarme === 'passata' ? 'Passata' : 'Vicina' }}</span>@endif @endif</td>
                <td>{{ AccessoAtti::STATI[$r->stato()] }}@if ($r->esito && ! $r->annullata_il)<br><small>{{ AccessoAtti::ESITI[$r->esito] }}</small>@endif</td></tr>
        @endforeach
    </x-tabella>{{ $richieste->links('pagine') }}
    @can('dirigenza')
        <x-modale id="modale-pubblica" titolo="Registro degli accessi sul sito" :azione="route('accesso-atti.pubblicazione')" metodo="put">
            <p class="col-12">La pagina pubblica non mostra nomi: compaiono solo le richieste per cui è stato scritto un testo pubblico, con date, tipo ed esito.</p>
            <x-spunta nome="pubblicato" etichetta="Pubblica il registro degli accessi" :valore="impostazione('accessi_pubblicato') === '1'" col="col-12" />
            <x-spunta nome="documentale" etichetta="Includi anche l'accesso ai documenti (L. 241/1990)" :valore="impostazione('accessi_documentale_pubblico') === '1'" col="col-12" />
            <p class="col-12 small mb-0"><a href="{{ route('accesso-atti.esporta', ['formato' => 'csv', 'pubblico' => 1]) }}">Scarica in CSV la versione senza dati personali</a></p>
        </x-modale>
    @endcan
</x-layout>
