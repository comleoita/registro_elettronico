@php($ore = fn ($m) => \App\Services\ScuolaLavoro::ore($m))
<x-pdf :titolo="'Scuola-lavoro '.$classe->nome">@include('pdf.testata')<h1>Formazione scuola-lavoro (ex PCTO), classe {{ $classe->nome }}</h1>
<p class="c">{{ $classe->indirizzo }}, anno scolastico {{ $classe->annoScolastico->nome }}. Coordinatore: {{ $classe->coordinatore?->nominativo ?? 'da nominare' }}</p>
<table class="dati"><tr><th>Studente</th>@foreach ($anni as $a)<th>{{ $a }}</th>@endforeach<th>Ore</th><th>Monte ore</th><th>%</th><th>Situazione</th></tr>
@foreach ($righe as $r)<tr><td>{{ $r['alunno']->nominativo }}</td>@foreach ($anni as $a)<td>{{ $ore($r['anni'][$a] ?? 0) }}</td>@endforeach<td>{{ $ore($r['minuti']) }}</td><td>{{ $r['ore'] }}</td><td>{{ $r['percentuale'] }}</td><td @class(['no' => $r['stato'] === 'indietro'])>{{ \App\Services\ScuolaLavoro::STATI[$r['stato']] }}{{ $r['mancano'] ? ', mancano '.$ore($r['mancano']).' ore' : '' }}</td></tr>@endforeach</table>
@if ($attivita->isNotEmpty())<h2>Attività di ogni studente</h2>
<table class="dati"><tr><th style="width:24%">Studente</th><th>Attività</th><th style="width:22%">Periodo</th><th style="width:9%">Ore</th></tr>
@foreach ($righe as $r)@foreach ($attivita[$r['alunno']->id] ?? [] as $f)<tr><td>{{ $loop->first ? $r['alunno']->nominativo : '' }}</td><td>{{ $f->titolo }}{{ $f->ente ? ', '.$f->ente : '' }}</td><td>{{ $f->dal->format('d/m/Y') }} - {{ $f->al->format('d/m/Y') }}</td><td>{{ $ore($f->minuti) }}{{ $f->nel_triennio ? '' : ' *' }}</td></tr>@endforeach @endforeach</table>
@if ($attivita->flatten()->contains('nel_triennio', false))<p class="nota">* Prima del triennio: non conta nel monte ore.</p>@endif @endif</x-pdf>
