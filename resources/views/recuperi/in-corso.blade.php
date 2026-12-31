<x-layout titolo="Recuperi in corso d'anno" :percorso="['Scrutini' => route('scrutini.index')]">
    <p>Insufficienze degli scrutini già chiusi, da recuperare nelle ore di lezione. Il docente della materia inserisce la prova e il voto quando vuole, senza calendario.</p>
    @if ($classi->count() > 1)<form class="row"><x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->mapWithKeys(fn ($c) => [$c->id => $c->nome_completo])" :valore="request('classe')" vuoto="Tutte" col="col-md-4" data-invia /></form>@endif
    <x-tabella :colonne="['Classe', ...($periodi > 1 ? ['Periodo'] : []), 'Materia', 'Studenti', 'Prove inserite', 'Recuperati', '']" vuoto="Nessuna insufficienza da recuperare.">
        @foreach ($gruppi as $g)
            <tr><td>{{ $g['scrutinio']->classe->nome }}</td>@if ($periodi > 1)<td>{{ $g['scrutinio']->periodo->nome }}</td>@endif<td>{{ $g['materia']->nome }}</td><td>{{ $g['studenti'] }}</td><td>{{ $g['fatti'] }} su {{ $g['studenti'] }}</td><td>{{ $g['recuperati'] }}</td>
                <td><a href="{{ route('recuperi.in-corso.materia', [$g['scrutinio'], $g['materia']]) }}">Apri<span class="visually-hidden"> {{ $g['materia']->nome }} {{ $g['scrutinio']->classe->nome }}</span></a></td></tr>
        @endforeach
    </x-tabella>
</x-layout>
