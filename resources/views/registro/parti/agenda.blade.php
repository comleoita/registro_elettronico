<x-scheda titolo="Agenda del giorno">
    @forelse ($agenda as $e)<p><span class="badge bg-{{ $e->colore }}">{{ etichetta('tipi_evento', $e->tipo) }}</span> <strong>{{ $e->titolo }}</strong> {{ $e->materia_gruppo }}<br><small class="text-secondary">{{ $e->autore->nominativo }}</small>@if ($e->elemento?->vede(auth()->user())) · <a href="{{ route('corsi.elementi.show', $e->elemento) }}">Apri nella classe virtuale</a>@endif</p>@empty<p class="text-secondary">Nessun evento.</p>@endforelse
    <a href="{{ route('agenda.index', ['classe' => $classe->id, 'mese' => $data->format('Y-m')]) }}">Apri l'agenda della classe</a>
    @foreach (! modulo('corsi') ? [] : auth()->user()->cattedreAttive()->where('classe_id', $classe->id)->reject(fn ($c) => $c->sostegno()) as $c)<br><a href="{{ route('corsi.cattedra', $c) }}">Classe virtuale di {{ $c->materia_gruppo }}</a>@endforeach
</x-scheda>
