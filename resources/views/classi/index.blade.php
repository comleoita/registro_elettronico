<x-layout titolo="Classi">
    @can('gestione')
        <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('classi.create') }}">Nuova classe</a></x-slot:azioni>
    @endcan
    @if (! anno_corrente())<p>Nessun anno scolastico corrente: definirlo in Orario, Gestione orario.</p>@endif
    @if (count($plessi = \App\Models\Plesso::scelte()) > 1)<form class="row"><x-scelta nome="plesso" etichetta="Plesso" :opzioni="$plessi" :valore="request('plesso')" vuoto="Tutti" col="col-md-5" data-invia /></form>@endif
    <x-tabella :colonne="array_merge(['Classe', 'Ordine'], count($plessi) > 1 ? ['Plesso'] : [], ['Indirizzo', 'Coordinatore', 'Studenti'])" vuoto="Nessuna classe.">
        @foreach ($classi as $c)<tr><td><a href="{{ route('classi.show', $c) }}">{{ $c->nome }}</a></td><td>{{ etichetta('ordini', $c->ordine) }}</td>@if (count($plessi) > 1)<td>{{ $c->sede ?? '-' }}</td>@endif<td>{{ $c->indirizzo }}</td><td>{{ $c->coordinatore?->nominativo ?? '-' }}</td><td>{{ $c->iscrizioni_count }}</td></tr>@endforeach
    </x-tabella>
</x-layout>
