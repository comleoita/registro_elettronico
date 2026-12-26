<x-scheda titolo="Agenda del giorno">
    @forelse ($agenda as $e)<p><span class="badge bg-{{ $e->colore }}">{{ etichetta('tipi_evento', $e->tipo) }}</span> <strong>{{ $e->titolo }}</strong> {{ $e->materia_gruppo }}<br><small class="text-secondary">{{ $e->autore->nominativo }}</small></p>@empty<p class="text-secondary">Nessun evento.</p>@endforelse
    <a href="{{ route('agenda.index', ['classe' => $classe->id, 'mese' => $data->format('Y-m')]) }}">Apri l'agenda della classe</a>
</x-scheda>
