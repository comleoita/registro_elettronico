<x-layout :titolo="'Assenze per periodo '.$classe->nome" :percorso="['Registro' => route('registro.index'), $classe->nome => route('registro.show', $classe), 'Prospetti' => route('prospetti.index', $classe)]">
    <x-slot:azioni>
        <x-esporta rotta="prospetti.periodo.esporta" :parametri="[$classe]" />
    </x-slot:azioni>
    <form method="get" action="{{ route('prospetti.periodo', $classe) }}"><div class="row align-items-end">
        <x-campo nome="dal" etichetta="Dal" tipo="date" :valore="$dal" col="col-6 col-md-3" /><x-campo nome="al" etichetta="Al" tipo="date" :valore="$al" col="col-6 col-md-3" />
        <div class="col-md-6"><div class="form-group"><button class="btn btn-primary btn-sm">Mostra</button>
            @foreach ($periodi as $p)<a class="btn btn-link btn-sm" href="{{ route('prospetti.periodo', [$classe, 'dal' => $p->inizio->format('Y-m-d'), 'al' => $p->fine->format('Y-m-d')]) }}">{{ $p->nome }}</a>@endforeach</div></div>
    </div></form>
    <x-scheda titolo="Totali">
        <x-tabella :colonne="['Studente', ...array_values(\App\Services\ProspettiClasse::conteggi()), 'Da giustificare', 'Ore di assenza', 'Di cui conteggiate', 'Ore di lezione', 'Assenza']" vuoto="Nessuno studente.">
            @foreach ($alunni as $a)@php
                $f = $totali[$a->id];
                $p = \App\Services\ProspettiClasse::percentuale($f['ore_conteggiate'], $dovute[$a->id]);
            @endphp
                <tr><th scope="row">{{ $a->nominativo }}</th>@foreach (array_keys(\App\Services\ProspettiClasse::conteggi()) as $k)<td>{{ $f[$k] ?? 0 }}</td>@endforeach <td>{{ $f['da_giustificare'] }}</td><td>{{ $f['ore'] }}</td><td>{{ $f['ore_conteggiate'] }}</td><td>{{ $dovute[$a->id] }}</td>
                    <td @class(['insufficiente' => $p > config('registro.soglia_assenze')])>{{ $p === null ? '-' : \App\Support\Valutazione::numero($p, 1).'%' }}{{ $p > config('registro.soglia_assenze') ? ' *' : '' }}</td></tr>
            @endforeach
        </x-tabella>
        <p class="nota mb-0">Le ore di lezione sono quelle previste dall'orario. La percentuale non conta le assenze in deroga. L'asterisco segna chi supera il {{ config('registro.soglia_assenze') }}% nel periodo.</p>
    </x-scheda>
    @if ($materie->isNotEmpty())
        <x-scheda titolo="Per materia">
            <p>Ore di assenza su ore di lezione firmate, con la percentuale.</p>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Assenze per materia">
                <table class="table table-sm table-hover align-middle tabellone">
                    <thead><tr><th scope="col">Studente</th>@foreach ($materie as $m)<th scope="col" title="{{ $m->nome }}"><abbr title="{{ $m->nome }}">{{ $m->sigla }}</abbr></th>@endforeach</tr></thead>
                    <tbody>@foreach ($alunni as $a)<tr><th scope="row">{{ $a->nominativo }}</th>
                        @foreach ($materie as $m)@php
                            $ass = $perMateria[$m->id]['assenze'][$a->id] ?? 0;
                            $svolte = $perMateria[$m->id]['svolte'][$a->id] ?? 0;
                            $p = \App\Services\ProspettiClasse::percentuale($ass, $svolte);
                        @endphp
                            <td>@if ($svolte){{ $ass }}/{{ $svolte }}<br><small>{{ \App\Support\Valutazione::numero($p, 1) }}%</small>@else - @endif</td>@endforeach
                    </tr>@endforeach</tbody>
                </table>
            </div>
            <p class="nota mb-0">{{ $materie->map(fn ($m) => $m->sigla.' = '.$m->nome)->join(', ') }}.</p>
        </x-scheda>
    @endif
</x-layout>
