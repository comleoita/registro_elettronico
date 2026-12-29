@use('App\Models\Inventario\Ricognizione')
<x-layout titolo="Ricognizioni" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index')]">
    <x-slot:azioni>@can('tiene-inventario')@if (! $aperta)<button type="button" class="btn btn-primary btn-sm" data-modale="#modale-apri">Nuova ricognizione</button>@endif @endcan </x-slot:azioni>
    <p>Controllo materiale dei beni: ogni cinque anni, per il rinnovo ogni dieci, o quando cambia il DSGA. Prossima ricognizione: {{ $scadenze['ricognizione']?->format('d/m/Y') ?? 'da definire' }}; prossimo rinnovo: {{ $scadenze['rinnovo']?->format('d/m/Y') ?? 'da definire' }}.</p>
    <x-tabella :colonne="['Tipo', 'Iniziata', 'Controllati', 'Stato']" vuoto="Nessuna ricognizione.">
        @foreach ($ricognizioni as $x)<tr><td><a href="{{ route('magazzino.inventario.ricognizioni.show', $x) }}">{{ Ricognizione::TIPI[$x->tipo] }}</a></td><td>@giorno($x->dal)</td><td>{{ $x->controllati }} su {{ $x->rilievi_count }}</td><td>{{ $x->chiusa_il ? 'Chiusa il '.$x->chiusa_il->format('d/m/Y') : 'In corso' }} @include('protocollo.inriga', ['di' => $x])</td></tr>@endforeach
    </x-tabella>{{ $ricognizioni->links('pagine') }}
    @can('tiene-inventario')
        <x-modale id="modale-apri" titolo="Nuova ricognizione" :azione="route('magazzino.inventario.ricognizioni.store')" salva="Apri" larga>
            <x-scelta nome="tipo" etichetta="Tipo" :opzioni="Ricognizione::TIPI" valore="periodica" required /><x-campo nome="dal" etichetta="Inizia il" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" required />
            <x-campo nome="nomina" etichetta="Atto di nomina della commissione" maxlength="200" col="col-12" />
            <x-area nome="commissione" etichetta="Commissione: un nome per riga, almeno tre" righe="3" />
            <details class="col-12 mb-3"><summary>Solo per il passaggio di consegne</summary><div class="row mt-3">
                @foreach (Ricognizione::INTERVENUTI as $k => $nome)<x-campo :nome="'intervenuti['.$k.']'" :etichetta="$nome" maxlength="150" />@endforeach
                <x-campo nome="cessazione_il" etichetta="Il DSGA lascia l'ufficio il" tipo="date" :max="today()->format('Y-m-d')" /></div></details>
        </x-modale>
    @endcan
</x-layout>
