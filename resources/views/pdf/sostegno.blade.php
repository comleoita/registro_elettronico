<x-pdf titolo="Registro di sostegno">@include('pdf.testata')<h1>Registro delle attività di sostegno</h1>
<p class="c">{{ $alunno->nominativo }}{{ $classe ? ' - classe '.$classe->nome.' - a.s. '.$classe->annoScolastico->nome : '' }}</p>
<table class="dati"><thead><tr><th style="width:15%">Data</th><th style="width:8%">Ora</th><th>Attività svolta</th><th style="width:22%">Docente</th></tr></thead><tbody>
@forelse ($attivita as $s)<tr><td>@giorno($s->data)</td><td class="c">{{ $s->ora ? $s->ora.'ª' : '' }}</td><td>{!! nl2br(e($s->testo)) !!}</td><td>{{ $s->docente->nominativo }}</td></tr>@empty<tr><td colspan="4">Nessuna attività registrata.</td></tr>@endforelse
</tbody></table><p class="nota">Documento riservato: contiene dati particolari dello studente. Conservare nel fascicolo personale.</p></x-pdf>
