@php([$n, $tot] = $partecipazione)
<x-pdf :titolo="$c->titolo">@include('pdf.testata')<style>.barra { height: 8pt; background: #06c; } .esito td { padding: 2pt 4pt; vertical-align: middle; } .blocco { page-break-inside: avoid; }</style>
<h1>{{ $c->titolo }}</h1><p class="c">Consultazione {{ $c->anonima ? 'anonima' : 'nominale' }}, dal {{ $c->apre->format('d/m/Y') }} al {{ $c->chiude->format('d/m/Y') }}{{ $c->chiusa() ? '' : ' (ancora aperta)' }}</p>
<p>Partecipazione: <strong>{{ $n }} su {{ $tot }} ({{ $tot ? round($n * 100 / $tot) : 0 }}%)</strong>.@if (count($perRuolo) > 1) @foreach ($perRuolo as $r => [$x, $y]){{ $r }}: {{ $x }} su {{ $y }} ({{ round($x * 100 / max(1, $y)) }}%). @endforeach @endif</p>
@foreach ($esiti as $e)<div class="blocco"><h2>{{ $loop->iteration }}. {{ $e['domanda']['etichetta'] }}</h2>
@if ($e['nascosta'])<p>Troppo poche risposte per mostrarle.</p>@else<p class="nota">Risposte: {{ $e['risposte'] }}{{ $e['media'] !== null ? '. Media: '.number_format($e['media'], 2, ',', '') : '' }}</p>
@if ($e['valori'])<table class="esito">@foreach ($e['valori'] as [$nome, $q, $p])<tr><td style="width:38%">{{ $nome }}</td><td style="width:42%">@if ($p > 0)<div class="barra" style="width:{{ $p }}%"></div>@endif</td><td style="width:20%">{{ $q }} ({{ str_replace('.', ',', $p) }}%)</td></tr>@endforeach</table>@endif @endif</div>
@if ($e['testi'])<ul>@foreach ($e['testi'] as $t)<li class="pre">{{ $t }}</li>@endforeach</ul>@endif
@if (count($e['classi']) > 1)<table class="dati" style="margin-top:4pt"><tr><th>Classe</th><th>Risposte</th>@foreach ($e['valori'] as [$nome])<th>{{ $nome }}</th>@endforeach</tr>@foreach ($e['classi'] as [$nome, $m, $percentuali])<tr><td>{{ $nome }}</td><td>{{ $m }}</td>@foreach ($percentuali as $p)<td>{{ str_replace('.', ',', $p) }}%</td>@endforeach</tr>@endforeach</table>@endif
@endforeach</x-pdf>
