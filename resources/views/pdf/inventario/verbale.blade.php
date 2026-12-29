@use('App\Models\Inventario\Discarico')
@use('App\Services\Magazzino')
<x-pdf titolo="Verbale della commissione">@include('pdf.testata')
<h1>Verbale della commissione interna</h1>
<div class="testo"><p>Il giorno {{ $d->verbale_il?->format('d/m/Y') ?? '____________' }} la commissione interna ha esaminato i beni elencati qui sotto ({{ mb_strtolower(Discarico::CAUSE[$d->causa]) }}).</p>
@if ($d->verbale_commissione)<p class="pre">{{ $d->verbale_commissione }}</p>@endif</div>
@php($stima = $d->righe->contains(fn ($r) => $r->valore_stimato !== null))
<table class="dati"><thead><tr><th style="width:8%">Inv.</th><th>Descrizione</th><th style="width:18%">Valore in inventario</th>@if ($stima)<th style="width:18%">Valore stimato</th>@endif</tr></thead><tbody>
@foreach ($d->righe->sortBy('bene.numero_inventario') as $r)<tr><td>{{ $r->bene->numero_inventario }}</td><td>{{ $r->bene->nome }}</td><td>{{ Magazzino::euro($r->bene->valore) }}</td>@if ($stima)<td>{{ Magazzino::euro($r->valore_stimato) }}</td>@endif</tr>@endforeach
</tbody></table>
<table class="firme">@foreach (array_chunk($d->commissione ?? [], 2) as $coppia)<tr>@foreach ($coppia as $n)<td>{{ $n }}<br><br>______________________________</td>@endforeach @if (count($coppia) === 1)<td></td>@endif</tr>@endforeach</table></x-pdf>
