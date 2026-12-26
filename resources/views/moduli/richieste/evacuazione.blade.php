@php($mancano = $classi->count() - $classi->filter(fn ($c) => isset($verbali[$c->id]))->count())
<x-layout titolo="Prove di evacuazione">
    <x-slot:azioni><x-esporta rotta="moduli.evacuazione.esporta" :parametri="['giorno' => $giorno->format('Y-m-d')]" /></x-slot:azioni>
    <form class="row"><x-campo nome="giorno" etichetta="Giorno della prova" tipo="date" :valore="$giorno" col="col-md-3" data-invia /></form>
    @if ($giorni->count() > 1)<p>Altre prove: @foreach ($giorni->reject(fn ($g) => $g === $giorno->format('Y-m-d')) as $g)<a class="me-2" href="{{ route('moduli.evacuazione', ['giorno' => $g]) }}">{{ \Illuminate\Support\Carbon::parse($g)->format('d/m/Y') }}</a>@endforeach</p>@endif
    <div class="numeri"><div><strong @class(['insufficiente' => $mancano])>{{ $mancano }}</strong>Classi senza verbale</div><div><strong>{{ $totali['presenti'] }}</strong>Studenti presenti</div><div><strong @class(['insufficiente' => $totali['dispersi']])>{{ $totali['dispersi'] }}</strong>Dispersi</div><div><strong @class(['insufficiente' => $totali['feriti']])>{{ $totali['feriti'] }}</strong>Feriti</div></div>
    @if ($mancano)<x-scheda titolo="Classi che mancano"><p class="mb-0">{{ $classi->reject(fn ($c) => isset($verbali[$c->id]))->map(fn ($c) => $c->nome.($c->coordinatore ? ' ('.$c->coordinatore->nominativo.')' : ''))->join(', ') }}</p></x-scheda>@endif
    <x-scheda titolo="Verbali consegnati"><x-tabella :colonne="['Classe', 'Docente', 'Allarme', 'Arrivo', 'Punto di raccolta', 'Presenti', 'Dispersi', 'Feriti', '']" vuoto="Nessun verbale in questo giorno.">
        @foreach ($classi as $c)@if ($v = $verbali[$c->id] ?? null)<tr><td>{{ $c->nome }}</td><td>{{ $v->autore->nominativo }}</td>@foreach (['allarme', 'arrivo', 'punto', 'presenti'] as $k)<td>{{ $v->risposte[$k] ?? '' }}</td>@endforeach @foreach (['dispersi', 'feriti'] as $k)<td @class(['insufficiente' => (int) ($v->risposte[$k] ?? 0)])>{{ $v->risposte[$k] ?? '' }}</td>@endforeach<td><a href="{{ route('moduli.richieste.show', $v) }}">Apri</a></td></tr>@endif @endforeach
    </x-tabella></x-scheda>
</x-layout>
