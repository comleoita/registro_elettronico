<x-layout titolo="Formazione scuola-lavoro (ex PCTO)" :percorso="['Attività' => route('attivita.index')]">
    <x-slot:azioni>@if ($righe->isNotEmpty())<x-esporta rotta="scuola-lavoro.esporta" />
        <a class="btn btn-outline-primary btn-sm" href="{{ route('scuola-lavoro.dati', ['formato' => 'xlsx'] + request()->only('anno')) }}">Tutte le attività (Excel)</a>@endif
        @can('dirigenza')<a class="btn btn-outline-primary btn-sm" href="{{ route('scuola-lavoro.minimi') }}">Ore minime</a>@endcan </x-slot:azioni>
    @if ($tutor)<div class="alert alert-info">Sei tutor di {{ $tutor === 1 ? 'un percorso' : "$tutor percorsi" }} in corso. <a href="{{ route('scuola-lavoro.percorsi.index') }}">Vedi presenze e documenti</a></div>@endif
    @if ($tutte)
        <form class="row align-items-end"><x-scelta nome="anno" etichetta="Anno scolastico" :opzioni="$anni" :valore="$anno?->id" col="col-md-3" data-invia /></form>
        <div class="numeri"><div><strong>{{ $righe->sum('studenti') }}</strong>Studenti del triennio</div><div><strong>{{ $righe->sum('completi') }}</strong>Hanno completato il monte ore</div><div><strong>{{ $righe->sum('indietro') }}</strong>Sono indietro</div></div>
        <p>Referenti di istituto: {{ $referenti->join(', ') ?: 'da nominare' }}.@can('dirigenza') <a href="{{ route('incarichi.create', ['tipo' => 'fsl_istituto']) }}">Nomina</a>@endcan</p>
    @endif
    @if ($righe->isNotEmpty() || $tutte)
        <x-scheda titolo="Classi">
            <x-tabella :colonne="['Classe', 'Coordinatore e referenti', 'Monte ore', 'Studenti', 'Completi', 'Indietro', 'Media del monte ore']" vuoto="Nessuna classe del triennio.">
                @foreach ($righe as $r)
                    <tr><td><a href="{{ route('scuola-lavoro.classe', $r['classe']) }}"><strong>{{ $r['classe']->nome }}</strong></a><small class="d-block text-secondary">{{ $r['classe']->indirizzo }}</small></td>
                        <td>{{ $r['classe']->coordinatore?->nominativo ?? 'Coordinatore da nominare' }}@if ($r['referenti']->isNotEmpty())<small class="d-block text-secondary">Referente: {{ $r['referenti']->join(', ') }}</small>@endif</td>
                        <td>{{ $r['ore']->join(' / ') ?: 'da definire' }}</td><td>{{ $r['studenti'] }}</td><td>{{ $r['completi'] }}</td>
                        <td>@if ($r['indietro'])<span class="stato stato-fsl-indietro"><span aria-hidden="true">!</span> {{ $r['indietro'] }}</span>@else 0 @endif</td>
                        <td>@if ($r['media'] !== null)@include('scuola-lavoro.barra', ['r' => ['percentuale' => $r['media'], 'stato' => 'in_linea']])@endif</td></tr>
                @endforeach
            </x-tabella>
            <p class="small text-secondary mb-0">È indietro chi non ha un terzo delle ore per ogni anno già concluso: 33% in quarta, 66% in quinta.</p>
        </x-scheda>
    @endif
</x-layout>
