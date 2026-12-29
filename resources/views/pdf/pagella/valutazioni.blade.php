@php($voti = $ordine === 'primaria' ? 'Giudizio sintetico' : 'Voto (in cifre e in lettere)')
<table class="m"><tr><th colspan="{{ 1 + $scrutini->count() * 2 }}" class="c">VALUTAZIONI PERIODICHE</th></tr>
<tr><td class="c g">DISCIPLINE<br><span class="e">{{ $voti }}</span></td>@foreach ($scrutini as $s)<td colspan="2" class="c">{{ $s->periodo->nome }}</td>@endforeach</tr>
@foreach ($materie as $m)<tr><td class="d">{{ $m->nome }}</td>@foreach ($scrutini as $s)@php([$cifre, $lettere] = $pagella->testo($pagella->voto($s, $a, $m->id), $ordine))@if ($ordine === 'primaria')<td class="c" colspan="2">{{ $lettere }}</td>@else<td class="c">{{ $cifre !== '' && $cifre !== 'N.C.' ? "$cifre/10" : $cifre }}</td><td class="c">{{ $lettere }}{{ $cifre !== '' && $cifre !== 'N.C.' ? '/decimi' : '' }}</td>@endif @endforeach</tr>@endforeach
<tr><td class="d g">Comportamento</td>@foreach ($scrutini as $s)@php($e = $pagella->esito($s, $a))@php([$cifre, $lettere] = $pagella->numero($e?->comportamento, $ordine))@if ($ordine === 'primaria')<td class="c" colspan="2">{{ $lettere }}</td>@else<td class="c">{{ $cifre !== '' ? "$cifre/10" : '' }}</td><td class="c">{{ $lettere }}{{ $cifre !== '' ? '/decimi' : '' }}</td>@endif @endforeach</tr></table>
@if ($ordine === 'primaria')
<table class="m note"><tr><td colspan="2" class="c g">Descrizione dei giudizi sintetici delle discipline (Allegato A dell'O.M. 9 gennaio 2025, n. 3)</td></tr>
@foreach (config('registro.descrizioni_primaria') as $k => $t)<tr><td class="g" style="width:15%">{{ config('registro.giudizi_primaria')[$k] }}</td><td>{{ $t }}</td></tr>@endforeach</table>
@endif
@include('pdf.pagella.firme')
