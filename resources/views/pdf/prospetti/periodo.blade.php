<x-pdf :titolo="'Assenze '.$classe->nome">
<style>
@page { margin: 10mm; }
.testata { margin-bottom: 6pt; } .testata .emblema { height: 30pt; } .testata .ministero { height: 12pt; } .testata .nome { font-size: 10pt; }
h1 { font-size: 11.5pt; margin: 4pt 0 6pt; }
table.dati th, table.dati td { padding: .3pt 3pt; font-size: 7.5pt; text-align: center; line-height: .95; } table.dati .chi { text-align: left; font-weight: normal; }
.nuova { page-break-before: always; }
</style>
@include('pdf.testata')
<h1>Assenze della classe {{ $classe->nome }} dal {{ $dal->format('d/m/Y') }} al {{ $al->format('d/m/Y') }}</h1>
<table class="dati">
    <thead><tr><th class="chi">Studente</th>@foreach (\App\Services\ProspettiClasse::conteggi() as $n)<th>{{ $n }}</th>@endforeach <th>Da giustificare</th><th>Ore di assenza</th><th>Di cui conteggiate</th><th>Ore di lezione</th><th>% assenza</th></tr></thead>
    <tbody>@foreach ($alunni as $a)@php
        $f = $totali[$a->id];
        $p = \App\Services\ProspettiClasse::percentuale($f['ore_conteggiate'], $dovute[$a->id]);
    @endphp
        <tr><td class="chi">{{ $a->nominativo }}</td>@foreach (array_keys(\App\Services\ProspettiClasse::conteggi()) as $k)<td>{{ $f[$k] ?? 0 }}</td>@endforeach <td>{{ $f['da_giustificare'] }}</td><td>{{ $f['ore'] }}</td><td>{{ $f['ore_conteggiate'] }}</td><td>{{ $dovute[$a->id] }}</td>
            <td @class(['no' => $p > config('registro.soglia_assenze')])>{{ $p === null ? '-' : \App\Support\Valutazione::numero($p, 1) }}{{ $p > config('registro.soglia_assenze') ? ' *' : '' }}</td></tr>
    @endforeach</tbody>
</table>
<p class="nota">Ore di lezione previste dall'orario. La percentuale non conta le assenze in deroga. * oltre il {{ config('registro.soglia_assenze') }}% nel periodo.</p>
@if ($materie->isNotEmpty())
    <div class="nuova">
    <h1>Per materia: ore di assenza / ore di lezione firmate</h1>
    <table class="dati">
        <thead><tr><th class="chi">Studente</th>@foreach ($materie as $m)<th>{{ $m->sigla }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($alunni as $a)<tr><td class="chi">{{ $a->nominativo }}</td>
            @foreach ($materie as $m)@php
                $ass = $perMateria[$m->id]['assenze'][$a->id] ?? 0;
                $svolte = $perMateria[$m->id]['svolte'][$a->id] ?? 0;
            @endphp
                <td>@if ($svolte){{ $ass }}/{{ $svolte }}<br>{{ \App\Support\Valutazione::numero(\App\Services\ProspettiClasse::percentuale($ass, $svolte), 1) }}% @else - @endif</td>@endforeach
        </tr>@endforeach</tbody>
    </table>
    <p class="nota">{{ $materie->map(fn ($m) => $m->sigla.' = '.$m->nome)->join(', ') }}.</p>
    </div>
@endif
</x-pdf>
