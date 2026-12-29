@use('App\Models\Inventario\Discarico')
@use('App\Services\Magazzino')
<x-pdf :titolo="'Provvedimento di discarico'">@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $d, 'tipi' => 'discarico_inventario'])
<h1>Provvedimento di discarico {{ $d->emesso() ? 'n. '.$d->numero.' del '.$d->data->format('d/m/Y') : '(bozza, non ancora emesso)' }}</h1>
<div class="testo"><p>Il dirigente scolastico dispone il discarico dall'inventario dei beni elencati qui sotto (artt. 33 e 34, D.I. 129/2018).</p>
<p><strong>Causa:</strong> {{ Discarico::CAUSE[$d->causa] }}</p>
@if ($d->motivazione)<p><strong>Motivazione:</strong> <span class="pre">{{ $d->motivazione }}</span></p>@endif
@if ($d->responsabilita)<p><strong>{{ $d->responsabilita === 'reintegro' ? 'Obbligo di reintegro' : 'Nessuna responsabilità' }}:</strong> {{ $d->responsabilita_testo }}</p>@endif
@if ($d->denuncia)<p><strong>Denuncia:</strong> {{ $d->denuncia }}</p>@endif
@if ($d->commissione)<p><strong>Commissione interna:</strong> {{ implode(', ', $d->commissione) }}{{ $d->verbale_il ? ', verbale del '.$d->verbale_il->format('d/m/Y') : '' }}</p>@endif
@if ($d->avviso_il)<p><strong>Avviso di vendita:</strong> pubblicato il {{ $d->avviso_il->format('d/m/Y') }}, offerte entro il {{ $d->offerte_entro?->format('d/m/Y') }}</p>@endif
@if ($d->offerte)<p><strong>Offerte:</strong> {{ collect($d->offerte)->map(fn ($o) => $o['offerente'].' '.Magazzino::euro($o['importo']))->join('; ') }}</p>@endif
@if ($d->gara_deserta)<p>La gara è andata deserta.</p>@endif
@if ($d->destinatario)<p><strong>Destinatario:</strong> {{ $d->destinatario }}</p>@endif
@if ((float) $d->corrispettivo > 0)<p><strong>Prezzo:</strong> {{ Magazzino::euro($d->corrispettivo) }}{{ $d->versamento ? ', versamento: '.$d->versamento : '' }}</p>@endif
</div>
<table class="dati"><thead><tr><th style="width:8%">Inv.</th><th>Descrizione</th><th style="width:22%">Inventario</th><th style="width:16%">Valore</th></tr></thead><tbody>
@foreach ($d->righe->sortBy('bene.numero_inventario') as $r)<tr><td>{{ $r->bene->numero_inventario }}</td><td>{{ $r->bene->nome }}{{ $r->bene->seriale ? ', matricola '.$r->bene->seriale : '' }}</td><td>{{ $r->bene->registro->nome }}</td><td>{{ Magazzino::euro($r->bene->valore) }}</td></tr>@endforeach
</tbody></table>
<p><strong>Valore complessivo:</strong> {{ Magazzino::euro($d->righe->sum(fn ($r) => (float) $r->bene->valore)) }}</p>
<table class="firme"><tr><td>Il DSGA<br>{{ $d->emesso() ? $d->dsga : \App\Services\Inventario::dsga() }}<br><br>______________________________</td><td>Il dirigente scolastico<br>{{ $d->dirigente ?? impostazione('istituto_dirigente') }}<br><br>______________________________</td></tr></table></x-pdf>
