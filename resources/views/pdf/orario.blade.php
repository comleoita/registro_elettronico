<x-pdf titolo="Orario delle lezioni">
<style>.or td, .or th { border: .5pt solid #888; padding: 3pt; text-align: center; vertical-align: middle; font-size: 8pt; } .or th { background: #f0f0f0; } .or td { height: 30pt; } .or small { font-size: 6.5pt; color: #444; } .bozza { text-align: center; color: #b3203c; font-weight: bold; }</style>
@foreach ($pagine as $p)
@php($celle = $p['lezioni']->groupBy(fn ($l) => $l->giorno.'-'.$l->ora))
@include('pdf.testata')
<h1>Orario {{ ['classe' => 'della classe', 'docente' => 'del docente', 'aula' => 'del locale'][$tipo] }} {{ $p['nome'] }} - a.s. {{ anno_corrente()?->nome }}</h1>@if ($bozza)<p class="bozza">Bozza non pubblicata</p>@endif
<table class="or"><tr><th style="width:9%">Ora</th>@foreach ($giorni as $g)<th>{{ $g }}</th>@endforeach</tr>
@foreach ($p['ore'] ?? $ore as $o)<tr><th>{{ $o->numero }}ª<br><small>{{ $o->inizio }}-{{ $o->fine }}</small></th>@foreach ($giorni as $g => $_)<td>@foreach (($celle["$g-{$o->numero}"] ?? collect())->groupBy(fn ($l) => $l->cattedra->materia_id.'-'.$l->cattedra->gruppo_id.'-'.($tipo === 'classe' ? $l->aula_id : $l->cattedra->classe_id)) as $q)@if ($tipo === 'classe' && $loop->count > 1)<small><b>{{ $q[0]->cattedra->materia_gruppo }}</b><br>{{ $q->pluck('cattedra.docente.nominativo')->unique()->join(', ') }}{{ $q[0]->locale ? ' - '.$q[0]->locale : '' }}</small><br>@continue @endif<strong>{{ $tipo === 'classe' ? $q[0]->cattedra->materia_gruppo : $q[0]->cattedra->classe_gruppo }}</strong><br>{{ $tipo === 'classe' ? $q->pluck('cattedra.docente.nominativo')->unique()->join(', ') : $q[0]->cattedra->materia->nome }}@if ($tipo === 'aula')<br>{{ $q->pluck('cattedra.docente.cognome')->unique()->join(', ') }}@elseif ($q[0]->locale)<br><small>{{ $q[0]->locale }}</small>@endif<br>@endforeach @if (isset($p['disposizioni']["$g-{$o->numero}"]))<strong>{{ \App\Models\Disposizione::NOME }}</strong>@endif</td>@endforeach</tr>@endforeach</table>
@if (! $loop->last)<div class="salto"></div>@endif
@endforeach
</x-pdf>
