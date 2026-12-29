@use('Illuminate\Support\Carbon')
<x-pdf titolo="Segnalazioni dai plessi">@include('pdf.testata')<h1>Variazioni comunicate dai sub-consegnatari</h1>
<p class="c">{{ $sede ? 'Plesso: '.$sede.' - ' : '' }}dal {{ Carbon::parse($dal)->format('d/m/Y') }} al {{ Carbon::parse($al)->format('d/m/Y') }}</p>
<table class="dati"><thead><tr><th style="width:10%">Data</th><th style="width:13%">Plesso</th><th style="width:20%">Bene</th><th>Segnalazione</th><th style="width:13%">Segnalata da</th><th style="width:20%">Esito</th></tr></thead><tbody>
@forelse ($elenco as $s)<tr><td>{{ $s->created_at->format('d/m/Y') }}</td><td>{{ $s->sede }}</td><td>{{ $s->bene ? 'Inv. '.$s->bene->numero_inventario.' '.$s->bene->nome : '' }}</td><td>{{ $s->testo }}</td><td>{{ $s->autore }}</td><td>{{ $s->esito }}</td></tr>@empty<tr><td colspan="6">Nessuna segnalazione nel periodo.</td></tr>@endforelse
</tbody></table></x-pdf>
