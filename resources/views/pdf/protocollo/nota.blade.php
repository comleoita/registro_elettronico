<x-pdf titolo="Nota disciplinare">@include('pdf.testata')<h1>{{ $n->provvedimento ? 'Provvedimento disciplinare' : 'Nota disciplinare' }}</h1>
<table class="dati"><tr><th style="width:32%">Studente</th><td>{{ $n->alunno->nominativo }}</td></tr><tr><th>Classe</th><td>{{ $n->classe->nome_completo }}, a.s. {{ $n->classe->annoScolastico->nome }}</td></tr><tr><th>Data</th><td>{{ $n->data->format('d/m/Y') }}</td></tr><tr><th>Scritta da</th><td>{{ $n->autore?->nominativo }}</td></tr></table>
<h2>Fatto</h2><p class="pre">{{ $n->testo }}</p>
@if ($n->provvedimento)<h2>Provvedimento</h2><p class="pre">{{ $n->provvedimento }}</p>@endif</x-pdf>
