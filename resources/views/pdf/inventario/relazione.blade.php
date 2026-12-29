@use('App\Models\Inventario\Discarico')
<x-pdf titolo="Relazione del DSGA">@include('pdf.testata')
<h1>Relazione del DSGA sulle circostanze</h1>
<p><strong>{{ Discarico::CAUSE[$d->causa] }}</strong>{{ $d->denuncia ? ' - denuncia: '.$d->denuncia : '' }}</p>
<div class="testo"><p class="pre">{{ $d->relazione_dsga }}</p></div>
<table class="dati"><thead><tr><th style="width:8%">Inv.</th><th>Descrizione</th><th style="width:25%">Inventario</th></tr></thead><tbody>
@foreach ($d->righe->sortBy('bene.numero_inventario') as $r)<tr><td>{{ $r->bene->numero_inventario }}</td><td>{{ $r->bene->nome }}{{ $r->bene->seriale ? ', matricola '.$r->bene->seriale : '' }}</td><td>{{ $r->bene->registro->nome }}</td></tr>@endforeach
</tbody></table>
<table class="firme"><tr><td></td><td>Il DSGA<br>{{ $d->dsga ?? \App\Services\Inventario::dsga() }}<br><br>______________________________</td></tr></table></x-pdf>
