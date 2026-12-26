<x-layout :titolo="'Argomenti svolti '.$classe->nome" :percorso="[$classe->nome => route('classi.show', $classe)]">
    <p>Ore di educazione civica: <strong>{{ $civica }}</strong> su 33 previste (L. 92/2019). Ore di orientamento: <strong>{{ $orientamento }}</strong> su 30 (D.M. 328/2022).</p>
    <form class="row"><x-scelta nome="materia" etichetta="Materia" :opzioni="$materie->pluck('nome', 'id')" :valore="request('materia')" vuoto="Tutte" data-invia />@if ($classe->articolata())<x-scelta nome="gruppo" etichetta="Gruppo" :opzioni="$classe->gruppi->pluck('nome', 'id')" :valore="request('gruppo')" vuoto="Tutta la classe" data-invia />@endif</form>
    <x-tabella :colonne="['Data', 'Ora', 'Materia', 'Docente', 'Argomento']" vuoto="Nessuna lezione firmata.">
        @foreach ($lezioni as $l)<tr><td>@giorno($l->data)</td><td>{{ $l->ora }}ª</td><td>{{ $l->materia_gruppo ?: 'Supplenza' }}</td><td>{{ $l->docente->nominativo }}</td><td class="testo-libero">{{ $l->argomento }}</td></tr>@endforeach
    </x-tabella>{{ $lezioni->links('pagine') }}
</x-layout>
