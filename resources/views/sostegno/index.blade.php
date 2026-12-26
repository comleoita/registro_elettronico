<x-layout titolo="Registro di sostegno" :percorso="['Registro' => route('registro.index')]">
    <p>Dati riservati: li vedono solo i docenti dello studente e la dirigenza.</p>
    <x-tabella :colonne="['Studente', 'Classe', 'Docente', 'Attività', 'Ultima', '']" vuoto="Nessuno studente assegnato: lo fa la segreteria o la dirigenza dalla pagina Cattedre.">
        @foreach ($righe as $r)
            @php($d = $attivita[$r['alunno']->id] ?? null)
            <tr><td><a href="{{ route('sostegno.show', $r['alunno']) }}">{{ $r['alunno']->nominativo }}</a></td><td>{{ $r['classe']->nome }}</td><td>{{ $r['docente']->nominativo }}</td><td>{{ $d->n ?? 0 }}</td><td>{{ $d ? \Illuminate\Support\Carbon::parse($d->ultima)->format('d/m/Y') : '-' }}</td><td><a href="{{ route('registro.show', $r['classe']) }}">Firma in classe</a></td></tr>
        @endforeach
    </x-tabella>
</x-layout>
