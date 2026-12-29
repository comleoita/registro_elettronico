@use('App\Models\Magazzino\Bene')
<x-pdf :titolo="'Verbale di riconsegna n. '.$a->id.'/'.$numero">
@foreach (['Esemplare per la scuola', 'Esemplare per chi riconsegna'] as $esemplare)
<div @if ($loop->first) class="salto" @endif>@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $a, 'tipi' => 'verbale_riconsegna', 'fase' => 'riconsegna:'.$numero])
<p style="text-align:right" class="nota">{{ $esemplare }}</p>
<h1>Verbale di riconsegna n. {{ $a->id }}/{{ $numero }}</h1>
<div class="testo"><p>Il giorno {{ $righe[0]->restituito_il->format('d/m/Y') }} <strong>{{ $a->persona }}</strong> riconsegna alla scuola {{ $righe->count() === 1 ? 'il bene elencato' : 'i '.$righe->count().' beni elencati' }} qui sotto, {{ $righe->count() === 1 ? 'ricevuto' : 'ricevuti' }} con il verbale di consegna n. {{ $a->id }} del {{ $a->dal->format('d/m/Y') }}.</p></div>
<table class="dati"><thead><tr><th style="width:6%">N.</th><th>Bene</th><th style="width:22%">Stato alla riconsegna</th><th style="width:25%">Note</th></tr></thead><tbody>
@foreach ($righe as $i => $r)<tr><td>{{ $i + 1 }}</td><td>{{ $r->descrizione }}</td><td>{{ Bene::STATI[$r->stato_restituzione] ?? $r->stato_restituzione }}</td><td>{{ $r->note_restituzione }}</td></tr>@endforeach
</tbody></table>
<div class="testo" style="margin-top:10pt"><p>Con la riconsegna finisce la responsabilità di chi aveva in custodia i beni qui elencati.</p>
<p>Letto e sottoscritto. {{ comune_scuola() }}{{ comune_scuola() ? ', ' : '' }}{{ $righe[0]->restituito_il->format('d/m/Y') }}</p></div>
<table class="firme"><tr><td>{{ $righe[0]->riconsegna_dsga ? 'Il DSGA' : 'Per la scuola' }}<br>{{ $righe[0]->riconsegna_dsga ?: $righe[0]->ripreso_da }}<br><br>______________________________</td><td>Chi riconsegna<br>{{ $a->persona }}<br><br>______________________________</td></tr></table></div>
@endforeach
</x-pdf>
