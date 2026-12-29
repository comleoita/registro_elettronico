@use('App\Services\Magazzino')
<x-pdf titolo="Avviso di vendita">@include('pdf.testata')
<h1>Avviso di vendita di beni della scuola</h1>
<div class="testo"><p>La scuola vende i beni elencati qui sotto, usciti dall'uso. Chi è interessato presenta la propria offerta alla segreteria entro il <strong>{{ $d->offerte_entro?->format('d/m/Y') ?? '____________' }}</strong>.</p>
<p>L'avviso è pubblicato sul sito della scuola e comunicato agli studenti{{ $d->avviso_il ? ' il '.$d->avviso_il->format('d/m/Y') : '' }}.</p></div>
<table class="dati"><thead><tr><th style="width:8%">Inv.</th><th>Descrizione</th><th style="width:20%">Valore stimato</th></tr></thead><tbody>
@foreach ($d->righe->sortBy('bene.numero_inventario') as $r)<tr><td>{{ $r->bene->numero_inventario }}</td><td>{{ $r->bene->nome }}</td><td>{{ Magazzino::euro($r->valore_stimato) }}</td></tr>@endforeach
</tbody></table>
<table class="firme"><tr><td></td><td>Il dirigente scolastico<br>{{ $d->dirigente ?? impostazione('istituto_dirigente') }}<br><br>______________________________</td></tr></table></x-pdf>
