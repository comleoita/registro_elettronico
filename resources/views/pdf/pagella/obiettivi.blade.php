<table class="m obiettivi"><tr><th colspan="2" class="c">OBIETTIVI DI APPRENDIMENTO</th></tr>
<tr><td class="c g" style="width:26%">DISCIPLINA</td><td class="c">Principali obiettivi oggetto della valutazione {{ $finale ? 'finale' : 'periodica' }}</td></tr>
@foreach ($elenco as $r)<tr><td class="d">{{ $r['materia']->nome }}</td><td>@foreach ($r['obiettivi'] as $t)<div class="ob">- {{ $t }}</div>@endforeach</td></tr>@endforeach</table>
