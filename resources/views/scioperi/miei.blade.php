<x-layout titolo="Scioperi">
    <x-scheda><x-tabella :colonne="['Sciopero', 'La tua risposta', '']" vuoto="Nessuna comunicazione in corso.">
        @foreach ($scioperi as $s)<tr><td>{{ $s->nome }}</td><td>{{ \App\Models\Scioperi\Risposta::SCELTE[$s->risposte->first()?->scelta] ?? 'Nessuna' }}</td><td><a href="{{ route('scioperi.risposta', $s) }}">Apri</a></td></tr>@endforeach
    </x-tabella></x-scheda>
</x-layout>
