<x-pdf :titolo="'Registro di '.$docente->nominativo">@include('pdf.testata')
<h1>Registro del docente</h1>
<p class="c">{{ $docente->nominativo }}<br>{{ $materia->nome }} - classe {{ $classe->nome_completo }} - a.s. {{ $classe->annoScolastico->nome }}</p>
<style>table.dati td, table.dati th { font-size: 7.5pt; padding: 2pt 3pt; }</style>
<h2>Voti e assenze</h2>
<table class="dati"><thead><tr><th style="width:24%">Studente</th><th>Voti</th><th style="width:9%">Media</th><th style="width:11%">Ore di assenza</th></tr></thead><tbody>
@foreach ($alunni as $a)
@php
    $suoi = $voti[$a->id] ?? collect();
@endphp
<tr><td>{{ $a->nominativo }}</td><td>{{ $suoi->map(fn ($v) => $v->testo.' ('.mb_strtolower(etichetta('tipi_voto', $v->tipo)).', '.$v->data->format('d/m').($v->peso !== 100 ? ", peso {$v->peso}%" : '').')')->join('; ') }}</td><td class="c">{{ $suoi->isEmpty() ? '' : \App\Support\Valutazione::mediaTesto(\App\Support\Valutazione::media($suoi), $classe->ordine, $materia->tipo) }}</td><td class="c">{{ $assenze[$a->id] ?? 0 }}</td></tr>
@endforeach</tbody></table>
<h2>Lezioni svolte: {{ $lezioni->count() }} ore</h2>
@if ($lezioni->isNotEmpty())<table class="dati">@foreach ($lezioni as $l)<tr><td style="width:12%">@giorno($l->data)</td><td class="c" style="width:7%">{{ $l->ora }}ª</td><td>{{ $l->argomento }}</td></tr>@endforeach</table>@endif
</x-pdf>
