@php($ore = fn ($m) => \App\Services\ScuolaLavoro::ore($m))
<x-pdf :titolo="'Presenze '.$p->codice">@include('pdf.testata')<h1>Foglio presenze, formazione scuola-lavoro</h1>
<table class="dati"><tr><th>Studente</th><td>{{ $p->alunno->nominativo }}, classe {{ $p->alunno->classe?->nome }}</td><th>Percorso</th><td>{{ $p->codice }}, {{ $p->titolo }}</td></tr>
<tr><th>Struttura</th><td>{{ $p->convenzione->struttura->nome }}</td><th>Periodo</th><td>{{ $p->dal->format('d/m/Y') }} - {{ $p->al->format('d/m/Y') }}, {{ $p->ore_previste }} ore</td></tr>
<tr><th>Tutor interno</th><td>{{ $p->tutor?->nominativo }}</td><th>Tutor esterno</th><td>{{ $p->tutor_esterno }}</td></tr></table><br>
<table class="dati"><tr><th style="width:12%">Data</th><th style="width:9%">Entrata</th><th style="width:9%">Uscita</th><th style="width:7%">Ore</th><th>Attività svolta</th><th style="width:19%">{{ $vuoto ? 'Firma studente' : 'Convalida' }}</th>@if ($vuoto)<th style="width:19%">Firma tutor esterno</th>@endif</tr>
@if ($vuoto)@for ($i = 0; $i < 20; $i++)<tr><td style="height:17pt"></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>@endfor
@else @foreach ($giornate as $g)<tr><td>{{ $g->data->format('d/m/Y') }}</td><td>{{ $g->dalle }}</td><td>{{ $g->alle }}</td><td>{{ $ore($g->minuti) }}</td><td>{{ $g->attivita }}</td><td>{{ $g->convalida?->nominativo }}, {{ $g->convalidata_il->format('d/m/Y') }}</td></tr>@endforeach
<tr><th colspan="3">Totale</th><th>{{ $ore($giornate->sum('minuti')) }}</th><th colspan="2">{{ $p->frequenza() }}% delle ore previste</th></tr>@endif</table>
<table class="firme"><tr><td>Il tutor esterno<br><br>____________________________</td><td>Il tutor interno<br><br>____________________________</td></tr></table></x-pdf>
