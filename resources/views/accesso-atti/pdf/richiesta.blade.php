@use('App\Models\AccessoAtti')
<x-pdf titolo="Richiesta di accesso">@include('pdf.testata')<h1>{{ AccessoAtti::TIPI[$r->tipo] }}</h1><p class="c">Richiesta n. {{ $r->codice }}, scheda di registrazione</p>
<table class="dati">
<tr><th style="width:30%">Arrivata il</th><td>{{ $r->arrivata_il->format('d/m/Y') }} ({{ AccessoAtti::MEZZI[$r->mezzo] }})</td></tr>
<tr><th>Richiedente</th><td>{{ $r->richiedente }}@if ($r->email)<br>{{ $r->email }}@endif @if ($r->recapito)<br><span class="pre">{{ $r->recapito }}</span>@endif</td></tr>
@if ($r->alunno)<tr><th>Studente</th><td>{{ $r->alunno->nominativo }}</td></tr>@endif
<tr><th>Documenti o dati richiesti</th><td>{{ $r->oggetto }}</td></tr>
@if ($r->motivazione)<tr><th>Motivazione</th><td class="pre">{{ $r->motivazione }}</td></tr>@endif
@if ($r->allegati->isNotEmpty())<tr><th>Allegati</th><td>{{ $r->allegati->pluck('nome')->join(', ') }}</td></tr>@endif
</table></x-pdf>
