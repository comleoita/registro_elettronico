@php($u = auth()->user())
<x-layout titolo="Osservazioni">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('osservazioni.appunti') }}">Appunti personali</a>@if ($classe) <a class="btn btn-outline-primary btn-sm" href="{{ route('osservazioni.riepilogo', $classe) }}">Riepilogo per lo scrutinio</a> <button type="button" class="btn btn-primary btn-sm" data-modale="#modale-osservazione" data-dati="{{ json_encode(['titolo' => 'Nuova osservazione', 'campi' => ['alunno_id' => $filtri['alunno']]]) }}">Nuova osservazione</button>@endif</x-slot:azioni>
    <p class="mb-4">Le vedono la dirigenza e i docenti della classe; la famiglia solo quando lo sceglie chi scrive.@if (! $classe) Per aggiungerne una scegli la classe.@endif</p>
    @include('osservazioni.filtri')
    <x-tabella :colonne="['Data', 'Riguarda', 'Osservazione', 'Docente', '']" vuoto="Nessuna osservazione.">
        @foreach ($osservazioni as $o)
            <tr><td class="text-nowrap">@giorno($o->data)</td><td>{{ $o->alunno?->nominativo ?? 'Tutta la classe' }}<br><small class="text-secondary">{{ $o->classe->nome }}</small></td><td class="testo-libero">{{ $o->testo }}@if ($o->visibile_famiglia)<br><small class="text-secondary">Visibile alla famiglia</small>@endif</td><td>{{ $o->autore->nominativo }}</td>
                <td>@if ($o->autore_id === $u->id)<button type="button" class="btn btn-link btn-xs" data-modale="#modale-modifica" data-dati="{{ json_encode(['azione' => route('osservazioni.update', $o), 'campi' => ['data' => $o->data->format('Y-m-d'), 'testo' => $o->testo, 'visibile_famiglia' => $o->visibile_famiglia]]) }}">Modifica</button>@endif
                    @if ($o->autore_id === $u->id || $u->dirigente())<x-azione :url="route('osservazioni.destroy', $o)" metodo="delete" conferma="Eliminare l'osservazione?" classe="btn btn-link btn-xs">Elimina</x-azione>@endif</td></tr>
        @endforeach
    </x-tabella>{{ $osservazioni->links('pagine') }}
    @if ($classe)@include('osservazioni.modale')@endif
    <x-modale id="modale-modifica" titolo="Modifica l'osservazione" azione="" metodo="put"><x-campo nome="data" etichetta="Data" tipo="date" max="{{ today()->format('Y-m-d') }}" required /><x-area nome="testo" etichetta="Testo" righe="5" maxlength="3000" required /><x-spunta nome="visibile_famiglia" etichetta="Mostra anche alla famiglia (solo per uno studente)" col="col-12" /></x-modale>
</x-layout>
