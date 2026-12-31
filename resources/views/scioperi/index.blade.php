@use('App\Models\Scioperi\Sciopero')
<x-layout titolo="Scioperi">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('scioperi.create') }}">Nuovo sciopero</a></x-slot:azioni>
    <x-scheda><x-tabella :colonne="['Data', 'Sindacati', 'Personale', 'Durata', 'Stato', 'Adesione']" vuoto="Nessuno sciopero inserito.">
        @foreach ($scioperi as $s)<tr><td><a href="{{ route('scioperi.show', $s) }}">@giorno($s->data)</a></td><td>{{ \App\Services\Scioperi::inRiga($s->sigle) }}</td><td>{{ Sciopero::PERSONALE[$s->personale] }}</td><td>{{ Sciopero::DURATE[$s->durata] }}</td><td>{{ Sciopero::STATI[$s->stato] }}</td><td>{{ $s->stato === 'chiuso' ? \App\Services\Scioperi::percentuale($s->totali) : '-' }}</td></tr>@endforeach
    </x-tabella>{{ $scioperi->links('pagine') }}</x-scheda>
</x-layout>
