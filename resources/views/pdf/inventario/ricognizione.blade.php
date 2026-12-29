@use('App\Models\Inventario\Ricognizione')
@use('App\Models\Magazzino\Bene')
@use('App\Services\Magazzino')
@use('App\Services\DocumentiInventario')
<x-pdf titolo="Verbale di ricognizione">@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $x, 'tipi' => 'verbale_ricognizione'])
<h1>Verbale: {{ mb_strtolower(Ricognizione::TIPI[$x->tipo]) }}{{ $x->chiusa_il ? '' : ' (bozza)' }}</h1>
<div class="testo"><p>Controllo dei beni iniziato il {{ $x->dal->format('d/m/Y') }}{{ $x->chiusa_il ? ' e concluso il '.$x->chiusa_il->format('d/m/Y') : '' }}.</p>
@if ($x->nomina)<p><strong>Atto di nomina:</strong> {{ $x->nomina }}</p>@endif
@if ($x->commissione)<p><strong>Commissione:</strong> {{ implode(', ', $x->commissione) }}</p>@endif
@if ($x->tipo === 'consegne')<p>@foreach (Ricognizione::INTERVENUTI as $k => $nome)<strong>{{ $nome }}:</strong> {{ $x->intervenuti[$k] ?? '' }}<br>@endforeach<strong>Cessazione dall'ufficio:</strong> {{ $x->cessazione_il?->format('d/m/Y') }}</p>
@if ($giorni = DocumentiInventario::ritardo($x))<p>Il passaggio di consegne è concluso {{ $giorni }} giorni dopo la cessazione, oltre i 60 previsti.</p>@endif @endif
@if ($x->note)<p><strong>Note:</strong> <span class="pre">{{ $x->note }}</span></p>@endif</div>
@foreach ($gruppi as $titolo => $elenco)
    <h2>{{ $titolo }} ({{ $elenco->count() }})</h2>
    @if ($elenco->isEmpty())<p>Nessuno.</p>@elseif ($lungo ?? false)<p>Elenco completo in allegato, nelle pagine che seguono.</p>@else
    <table class="dati"><thead><tr><th style="width:7%">Inv.</th><th>Descrizione</th><th style="width:18%">Inventario</th><th style="width:15%">Dove</th><th style="width:10%">Stato</th><th style="width:12%">Valore</th>@if ($x->tipo === 'rinnovo')<th style="width:12%">Nuovo valore</th>@endif</tr></thead><tbody>
    @foreach ($elenco as $r)<tr><td>{{ $r->bene?->numero_inventario }}</td><td>{{ $r->descrizione }}{{ $r->note ? ' ('.$r->note.')' : '' }}</td><td>{{ $r->bene?->registro?->nome }}</td><td>{{ $r->aula?->nome }}</td><td>{{ $r->stato ? Bene::STATI[$r->stato] : '' }}</td><td>{{ Magazzino::euro($r->valore_prima) }}</td>@if ($x->tipo === 'rinnovo')<td>{{ Magazzino::euro($r->valore_nuovo) }}</td>@endif</tr>@endforeach
    </tbody></table>@endif
@endforeach
@php($firme = $x->tipo === 'consegne' ? collect(Ricognizione::INTERVENUTI)->map(fn ($nome, $k) => [$nome, $x->intervenuti[$k] ?? ''])->values()->all() : array_map(fn ($n) => ['Per la commissione', $n], $x->commissione ?: ['', '', '']))
<table class="firme">@foreach (array_chunk($firme, 2) as $coppia)<tr>@foreach ($coppia as [$ruolo, $nome])<td>{{ $ruolo }}<br>{{ $nome }}<br><br>______________________________</td>@endforeach @if (count($coppia) === 1)<td></td>@endif</tr>@endforeach</table></x-pdf>
