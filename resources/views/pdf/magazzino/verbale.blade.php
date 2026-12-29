@use('App\Models\Magazzino\Bene')
<x-pdf :titolo="'Verbale di consegna n. '.$a->id">
@foreach (['Esemplare per la scuola', 'Esemplare per chi riceve'] as $esemplare)
<div @if ($loop->first) class="salto" @endif>@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $a, 'tipi' => 'verbale_affidamento'])
<p style="text-align:right" class="nota">{{ $esemplare }}</p>
<h1>Verbale di consegna n. {{ $a->id }}</h1>
<div class="testo"><p>Il giorno {{ $a->dal->format('d/m/Y') }} la scuola consegna a <strong>{{ $a->persona }}</strong>{{ $a->luogo ? ', responsabile dei beni per: ' : '' }}@if ($a->luogo)<strong>{{ $a->luogo }}</strong>@endif{{ $a->luogo ? ',' : '' }} {{ $a->righe->count() === 1 ? 'il bene elencato' : 'i '.$a->righe->count().' beni elencati' }} qui sotto.</p></div>
<table class="dati"><thead><tr><th style="width:6%">N.</th><th>Bene</th><th style="width:22%">Stato alla consegna</th></tr></thead><tbody>
@foreach ($a->righe->sortBy('id')->values() as $i => $r)<tr><td>{{ $i + 1 }}</td><td>{{ $r->descrizione }}</td><td>{{ Bene::STATI[$r->stato_consegna] ?? $r->stato_consegna }}</td></tr>@endforeach
</tbody></table>
@if ($a->note)<p><strong>Note:</strong> {{ $a->note }}</p>@endif
<div class="testo" style="margin-top:10pt"><p>Chi riceve i beni ne è affidatario: li custodisce con cura, li usa per le attività della scuola, segnala subito guasti e smarrimenti e li restituisce quando la scuola li richiede o quando termina il servizio. La sua responsabilità finisce con la riconsegna (art. 35, D.I. 129/2018).</p>
<p>Letto e sottoscritto in due esemplari. {{ comune_scuola() }}{{ comune_scuola() ? ', ' : '' }}{{ $a->dal->format('d/m/Y') }}</p></div>
<table class="firme"><tr><td>{{ $a->dsga ? 'Il DSGA' : 'Per la scuola' }}<br>{{ $a->dsga ?: $a->operatore }}<br><br>______________________________</td><td>Per ricevuta<br>{{ $a->persona }}<br><br>______________________________</td></tr></table></div>
@endforeach
</x-pdf>
