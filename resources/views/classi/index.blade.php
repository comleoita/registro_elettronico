<x-layout titolo="Classi">
    @can('gestione')
        <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('classi.create') }}">Nuova classe</a></x-slot:azioni>
    @endcan
    @if (! anno_corrente())<p>Nessun anno scolastico corrente: definirlo in Orario, Gestione orario.</p>@endif
    <x-tabella :colonne="['Classe', 'Ordine', 'Indirizzo', 'Coordinatore', 'Studenti']" vuoto="Nessuna classe.">
        @foreach ($classi as $c)<tr><td><a href="{{ route('classi.show', $c) }}">{{ $c->nome }}</a></td><td>{{ etichetta('ordini', $c->ordine) }}</td><td>{{ $c->indirizzo }}</td><td>{{ $c->coordinatore?->nominativo ?? '-' }}</td><td>{{ $c->iscrizioni_count }}</td></tr>@endforeach
    </x-tabella>
</x-layout>
