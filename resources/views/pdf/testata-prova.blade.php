<x-pdf titolo="Anteprima della testata">@include('pdf.testata')
<h1>Documento di prova</h1>
<div class="testo"><p>Così appaiono i documenti con questa testata: circolari, verbali, certificati, elenchi e tutte le altre stampe.</p>
<p>Questo testo è inventato e serve solo a vedere lo spazio che resta sotto. Il documento non viene salvato né protocollato.</p></div>
<table class="dati"><thead><tr><th>Classe</th><th>Attività</th><th>Orario</th></tr></thead><tbody>@foreach (['1ª A' => 'Accoglienza', '2ª B' => 'Laboratorio di scienze', '3ª C' => 'Visita al museo'] as $c => $a)<tr><td>{{ $c }}</td><td>{{ $a }}</td><td>8:00 - 12:00</td></tr>@endforeach</tbody></table>
<table class="firme"><tr><td></td><td>Il Dirigente scolastico<br>{{ nome_dirigente() }}</td></tr></table></x-pdf>
