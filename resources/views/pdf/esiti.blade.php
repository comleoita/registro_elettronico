@php($classe = $scrutinio->classe)
<x-pdf titolo="Esiti dello scrutinio finale">@include('pdf.testata')
<h1 style="font-size:18pt">Classe {{ $classe->nome_completo }}</h1>
<p class="c" style="font-size:12pt">Esiti dello scrutinio finale - a.s. {{ $classe->annoScolastico->nome }}</p>
<table class="dati" style="font-size:11.5pt"><thead><tr><th style="width:8%">N.</th><th>Studente</th><th style="width:42%">Esito</th></tr></thead><tbody>
@foreach ($righe as $r)<tr><td>{{ $loop->iteration }}</td><td>{{ $r['nome'] }}</td><td>{{ $r['esito'] }}</td></tr>@endforeach
</tbody></table>
<table class="firme"><tr><td>{{ comune_scuola() }}{{ comune_scuola() ? ', ' : '' }}{{ today()->format('d/m/Y') }}</td><td>Il dirigente scolastico<br>{{ impostazione('istituto_dirigente') }}</td></tr></table>
<p class="nota">Da affiggere solo all'interno della scuola. Non pubblicare su siti, social o albo online.</p></x-pdf>
