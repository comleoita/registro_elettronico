<x-layout :titolo="'Assenze '.$classe->nome" :percorso="['Registro' => route('registro.index'), $classe->nome => route('registro.show', $classe), 'Prospetti' => route('prospetti.index', $classe)]">
    <x-slot:azioni>
        <x-esporta rotta="prospetti.assenze.esporta" :parametri="[$classe]" />
    </x-slot:azioni>
    <nav class="prospetto-periodo" aria-label="Periodo">
        @if ($prima)<a class="btn btn-outline-primary btn-sm" href="{{ route('prospetti.assenze', [$classe, 'vista' => $vista, 'data' => $prima->format('Y-m-d')]) }}">&lsaquo; {{ $vista === 'mese' ? 'Mese prima' : 'Settimana prima' }}</a>@endif
        <h2 class="h5 mb-0">{{ $titolo }}</h2>
        @if ($dopo)<a class="btn btn-outline-primary btn-sm" href="{{ route('prospetti.assenze', [$classe, 'vista' => $vista, 'data' => $dopo->format('Y-m-d')]) }}">{{ $vista === 'mese' ? 'Mese dopo' : 'Settimana dopo' }} &rsaquo;</a>@endif
        <span class="ms-md-auto">@foreach (['settimana' => 'Settimana', 'mese' => 'Mese'] as $k => $n)<a @class(['btn btn-sm', 'btn-primary' => $vista === $k, 'btn-outline-primary' => $vista !== $k]) @if ($vista === $k) aria-current="true" @endif href="{{ route('prospetti.assenze', [$classe, 'vista' => $k, 'data' => $giorno->format('Y-m-d')]) }}">{{ $n }}</a> @endforeach</span>
    </nav>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Tabella delle assenze">
        <table class="table table-sm table-bordered align-middle tabellone prospetto">
            <thead><tr><th scope="col">Studente</th>
                @foreach ($giorni as $g)<th scope="col" @class(['chiuso' => $g['chiusura'] !== null])@if ($g['chiusura'] !== null) title="{{ $g['chiusura'] }}" @endif>{{ mb_substr(config('registro.giorni')[$g['data']->dayOfWeekIso], 0, 2) }}<br>{{ $g['data']->day }}@if ($g['chiusura'] !== null)<span class="visually-hidden">, senza lezione</span>@endif</th>@endforeach
                @foreach ($sigle as $tipo => $s)<th scope="col" class="totale" title="{{ config('registro.tipi_presenza')[$tipo] }}"><span aria-hidden="true">Tot.<br>{{ $s }}</span><span class="visually-hidden">Totale {{ config('registro.tipi_presenza')[$tipo] }}</span></th>@endforeach
            </tr></thead>
            <tbody>
            @forelse ($righe as $r)
                <tr><th scope="row">{{ $r['alunno']->nominativo }}</th>
                    @foreach ($r['celle'] as $d => $c)<td @class(['chiuso' => $giorni[$d]['chiusura'] !== null, 'segnato' => ! in_array($c, ['', '=', '-'], true)])>{{ $c }}</td>@endforeach
                    @foreach ($r['totali'] as $n)<td class="totale">{{ $n ?: '' }}</td>@endforeach
                </tr>
            @empty<tr><td colspan="{{ 1 + $giorni->count() + count($sigle) }}">Nessuno studente in questo periodo.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <dl class="prospetto-legenda">@foreach ($legenda as $s => $n)<div><dt>{{ $s }}</dt><dd>{{ $n }}</dd></div>@endforeach</dl>
    <p class="text-secondary">Casella vuota: presente, oppure giorno non ancora compilato.</p>
</x-layout>
