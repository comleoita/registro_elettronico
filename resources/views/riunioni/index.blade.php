@php($personale = auth()->user()->personale())
<x-layout :titolo="$vista === 'tutte' ? 'Calendario delle riunioni' : 'Le tue riunioni'">
    <x-slot:azioni>@if ($daFirmare)<a class="btn btn-outline-primary btn-sm" href="{{ route('riunioni.firma') }}">Da firmare ({{ $daFirmare }})</a>@endif @if ($crea)<a class="btn btn-primary btn-sm" href="{{ route('riunioni.create') }}">Nuova riunione</a>@endif</x-slot:azioni>
    @if ($personale && $crea)<ul class="nav nav-tabs mb-4">@foreach (['mie' => 'Le tue riunioni', 'tutte' => 'Calendario'] as $k => $n)<li class="nav-item"><a @class(['nav-link', 'active' => $vista === $k]) href="{{ route('riunioni.index', ['vista' => $k]) }}">{{ $n }}</a></li>@endforeach</ul>@endif
    <form class="row align-items-end"><input type="hidden" name="vista" value="{{ $vista }}"><x-campo nome="q" etichetta="Titolo o argomento" :valore="request('q')" col="col-md-3" /><x-scelta nome="tipo" etichetta="Tipo" :opzioni="$tipi" :valore="request('tipo')" vuoto="Tutti" col="col-md-3" data-invia /><x-scelta nome="stato" etichetta="Stato" :opzioni="\App\Models\Riunione::STATI" :valore="request('stato')" vuoto="Tutti" col="col-md-2" data-invia />@if ($classi->isNotEmpty())<x-scelta nome="classe" etichetta="Classe" :opzioni="$classi" :valore="request('classe')" vuoto="Tutte" col="col-md-2" data-invia />@endif<x-campo nome="dal" etichetta="Dal" tipo="date" :valore="request('dal')" col="col-6 col-md-2" /><x-campo nome="al" etichetta="Al" tipo="date" :valore="request('al')" col="col-6 col-md-2" /><div class="col-md-2 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    @php($convocabili = $vista === 'tutte' && $riunioni->contains('stato', 'calendarizzata'))
    <div data-gruppo-caselle><x-tabella :colonne="array_values(array_filter([$convocabili ? 'Scegli' : null, 'Data', 'Orario', 'Riunione', 'Luogo', 'Stato', $vista === 'tutte' ? 'Lette' : null]))" vuoto="Nessuna riunione.">
        @foreach ($riunioni as $r)<tr>@if ($convocabili)<td>@if ($r->stato === 'calendarizzata')<input type="checkbox" form="modale-convoca-modulo" name="riunioni[]" value="{{ $r->id }}" aria-label="Convoca {{ $r->titolo }} del {{ $r->data->format('d/m/Y') }}">@endif</td>@endif
            <td>@giorno($r->data)</td><td>{{ $r->inizio }} - {{ $r->fine }}</td><td><a href="{{ route('riunioni.show', $r) }}">{{ $r->titolo }}</a></td><td>{{ $r->sede_riunione }}</td><td><span class="stato stato-{{ $r->stato }}">{{ \App\Models\Riunione::STATI[$r->stato] }}</span>@if ($r->live()) <span class="badge bg-danger">A distanza, in diretta</span>@endif</td>@if ($vista === 'tutte')<td>{{ $r->convocata_il ? $r->partecipanti->whereNotNull('letta_il')->count().'/'.$r->partecipanti->count() : '' }}</td>@endif</tr>@endforeach
    </x-tabella>
    @if ($convocabili)<button type="button" class="btn btn-outline-primary btn-sm" data-tutti>Seleziona tutte</button> <button type="button" class="btn btn-primary btn-sm" data-modale="#modale-convoca">Convoca le riunioni scelte</button>@endif</div>
    @if ($convocabili)<x-modale id="modale-convoca" titolo="Convoca le riunioni scelte" :azione="route('riunioni.convocaMolte')" salva="Invia le convocazioni" larga file>
        @include('riunioni.messaggio')
        <x-area nome="odg" etichetta="Ordine del giorno comune, un punto per riga" righe="4" aiuto="Vuoto: ogni riunione mantiene il suo." />
        <div class="col-12 mb-3"><label for="allegati-convoca">Allegati per tutte, ad esempio il calendario</label><input class="form-control" type="file" id="allegati-convoca" name="allegati[]" multiple></div>
        <x-spunta nome="avvisa_dirigente" etichetta="Invia convocazione anche al dirigente scolastico" col="col-12 mb-3" />
    </x-modale>@endif
    {{ $riunioni->links('pagine') }}
</x-layout>
