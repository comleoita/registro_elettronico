<x-layout :titolo="'Osservazioni '.$classe->nome" :percorso="['Osservazioni' => route('osservazioni.index', ['classe' => $classe->id])]">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('osservazioni.stampa', [$classe, 'periodo' => $periodo?->id ?? 0]) }}">PDF</a></x-slot:azioni>
    <form class="row"><x-scelta nome="periodo" etichetta="Periodo" :opzioni="$periodi->pluck('nome', 'id')->all() + [0 => 'Tutto l\'anno']" :valore="$periodo?->id ?? 0" data-invia /></form>
    @if ($osservazioni->has(0))<x-scheda titolo="Tutta la classe">@include('osservazioni.elenco', ['voci' => $osservazioni[0]])</x-scheda>@endif
    <x-tabella :colonne="['Studente', 'Osservazioni', 'Note sul registro']" vuoto="Nessuno studente iscritto.">
        @foreach ($alunni as $a)<tr><td>{{ $a->nominativo }}</td><td>@if ($osservazioni->has($a->id))@include('osservazioni.elenco', ['voci' => $osservazioni[$a->id]])@else<span class="text-secondary">Nessuna</span>@endif</td><td>@forelse (($note[$a->id] ?? collect())->countBy('tipo') as $t => $n){{ etichetta('tipi_nota', $t) }}: {{ $n }}<br>@empty<span class="text-secondary">Nessuna</span>@endforelse</td></tr>@endforeach
    </x-tabella>
</x-layout>
