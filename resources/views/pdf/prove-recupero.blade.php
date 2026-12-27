<x-pdf titolo="Prove di recupero">
@if ($elenchi)
@foreach ($prove as $p)<div @class(['salto' => ! $loop->last])>@include('pdf.testata')<h1>{{ $p->materia->nome }}: prova {{ mb_strtolower(etichetta('tipi_prova', $p->tipo)) }}</h1><p class="c">{{ $p->data->format('d/m/Y') }}, ore {{ $p->inizio }}-{{ $p->fine }}, {{ $p->aula?->nome ?? 'aula da assegnare' }}</p>
<table class="dati"><tr><th>N.</th><th>Studente</th><th>Classe</th><th style="width:40%">Firma</th></tr>@foreach ($p->studenti->sortBy('alunno.nominativo')->values() as $x)<tr><td>{{ $loop->iteration }}</td><td>{{ $x->alunno->nominativo }}</td><td>{{ $x->classe->nome }}</td><td style="height:20pt"></td></tr>@endforeach</table>
<h2>Docenti</h2><table class="dati"><tr><th>Docente</th><th>Ruolo</th><th style="width:40%">Firma</th></tr>@foreach ($p->docenti as $d)<tr><td>{{ $d->docente->nominativo }}</td><td>{{ \App\Models\Recuperi\Incaricato::RUOLI[$d->ruolo] }}</td><td style="height:20pt"></td></tr>@endforeach</table></div>@endforeach
@else
@include('pdf.testata')<h1>Calendario delle prove di recupero - a.s. {{ $s->annoScolastico->nome }}</h1>@unless ($s->pubblicata_il)<p class="c"><strong>Bozza non pubblicata</strong></p>@endunless
<table class="dati"><tr><th>Data</th><th>Ore</th><th>Materia</th><th>Prova</th><th>Classi</th><th>Aula</th><th>Docenti</th></tr>@foreach ($prove as $p)<tr><td>{{ $p->data->format('d/m/Y') }}</td><td>{{ $p->inizio }}-{{ $p->fine }}</td><td>{{ $p->materia->nome }}</td><td>{{ etichetta('tipi_prova', $p->tipo) }}</td><td>{{ $p->classi }}</td><td>{{ $p->aula?->nome }}</td><td>{{ $p->docenti->pluck('docente.nominativo')->join(', ') }}</td></tr>@endforeach</table>
<p class="nota">Gli studenti e le famiglie trovano le proprie prove nel registro elettronico.</p>
@endif</x-pdf>
