@php($anni = range(1, $i->durata()))
<div class="table-responsive"><table class="table table-sm sito-quadro"><caption>{{ $i->nome }}: ore settimanali per anno</caption><thead><tr><th scope="col">Materia</th>@foreach ($anni as $n)<th scope="col">{{ $n }}° anno</th>@endforeach</tr></thead><tbody>
@foreach ($i->materie->sortBy('posizione') as $m)@if (collect($anni)->contains(fn ($n) => $m->prevista($n)))<tr><th scope="row">{{ $m->materia }}</th>@foreach ($anni as $n)<td>{{ $m->prevista($n) ? $m->ore($n) : '-' }}</td>@endforeach</tr>@endif @endforeach
</tbody><tfoot><tr><th scope="row">Totale</th>@foreach ($anni as $n)<td>{{ $i->oreAnno($n) ?? '-' }}</td>@endforeach</tr></tfoot></table></div>
