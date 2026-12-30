<x-pdf titolo="Verbale di scarto">@include('pdf.testata')<h1>Verbale di scarto dei documenti</h1>
<p>Il giorno {{ $s->eseguito_il->format('d/m/Y') }} alle ore {{ $s->eseguito_il->format('H:i') }} si è proceduto allo scarto dei documenti compresi nella proposta n. {{ $s->id }}, il cui tempo di conservazione è scaduto.</p>
<table class="dati"><tr><th style="width:38%">Protocolli scartati</th><td>{{ $n }}, registrati fino al {{ $s->fino_a }}</td></tr>
<tr><th>Richiesta di autorizzazione</th><td>{{ $s->inviata_il?->format('d/m/Y') }}</td></tr>
<tr><th>Autorizzazione della Soprintendenza</th><td>{{ $s->autorizzazione }}, del {{ $s->autorizzata_il->format('d/m/Y') }}</td></tr>
<tr><th>Modalità</th><td>{{ $s->modalita }}</td></tr></table>
<p>I file sono stati eliminati dall'archivio del protocollo. Restano nel registro il numero, la data, l'oggetto e l'impronta di ogni documento. L'elenco completo è allegato.</p>
<table class="firme"><tr><td>L'incaricato<br>{{ $chi->nominativo }}</td><td>Il dirigente scolastico<br>&nbsp;</td></tr></table></x-pdf>
