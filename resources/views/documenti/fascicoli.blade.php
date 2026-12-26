<x-layout titolo="Fascicoli PEI e PDP">
    <p>Studenti con una segnalazione o con documenti nel fascicolo. Per aprirne un altro cercalo per nome.</p>
    <form class="row align-items-end"><x-campo nome="q" etichetta="Studente" :valore="request('q')" col="col-md-4" /><x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->mapWithKeys(fn ($c) => [$c->id => $c->nome_completo])" :valore="request('classe')" vuoto="Tutte" col="col-md-4" data-invia /><x-spunta nome="mancanti" etichetta="Solo PEI o PDP da caricare" :valore="request()->boolean('mancanti')" col="col-md-2 mb-4" data-invia /><div class="col-md-2 mb-4"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    <x-tabella :colonne="['Studente', 'Classe', 'Segnalazione', 'Documenti']" vuoto="Nessuno studente.">
        @foreach ($alunni as $a)<tr><td><a href="{{ route('fascicoli.show', $a) }}">{{ $a->nominativo }}</a></td><td>{{ $a->classe?->nome }}</td><td>{{ $a->bes ? etichetta('bes', $a->bes) : '-' }}</td><td>{{ $a->documenti_count }}@if ($a->bes === 'L104' && ! $a->ha_pei) <span class="insufficiente">manca il PEI</span>@elseif (in_array($a->bes, ['DSA', 'BES']) && ! $a->ha_pdp) <span class="insufficiente">manca il PDP</span>@endif</td></tr>@endforeach
    </x-tabella>{{ $alunni->links('pagine') }}
</x-layout>
