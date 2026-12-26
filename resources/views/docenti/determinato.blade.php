<x-layout titolo="Docenti a tempo determinato" :percorso="['Docenti' => route('docenti.index')]">
    <ul class="nav nav-tabs mb-4">@foreach (['attivi' => 'In corso', 'scadenza' => 'In scadenza (30 giorni)', 'conclusi' => 'Conclusi', 'tutti' => 'Tutti'] as $k => $n)<li class="nav-item"><a @class(['nav-link', 'active' => $stato === $k]) href="{{ route('docenti.determinato', ['stato' => $k]) }}">{{ $n }}</a></li>@endforeach</ul>
    <x-tabella :colonne="['Docente', 'Tipo di contratto', 'Classe di concorso', 'Ore', 'Dal', 'Al', 'Sostituisce']" vuoto="Nessun contratto.">
        @foreach ($contratti as $c)<tr><td><a href="{{ route('docenti.show', $c->docente) }}">{{ $c->docente->nominativo }}</a></td><td>{{ etichetta('tipi_contratto', $c->tipo) }}</td><td>{{ $c->classeConcorso?->codice }}</td><td>{{ $c->ore_settimanali }}</td><td>@giorno($c->dal)</td><td>@giorno($c->al)</td><td>{{ $c->docenteSostituito?->nominativo ?? '-' }}</td></tr>@endforeach
    </x-tabella>
    {{ $contratti->links('pagine') }}
</x-layout>
