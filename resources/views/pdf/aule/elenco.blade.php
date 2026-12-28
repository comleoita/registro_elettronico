<x-pdf titolo="Classi e aule">
<style>table.classi td, table.classi th { font-size: {{ $grande ? 17 : 11.5 }}pt; padding: {{ $grande ? 7 : 4 }}pt 8pt; } h1 { font-size: {{ $grande ? 26 : 17 }}pt; } h2 { font-size: {{ $grande ? 18 : 13 }}pt; }</style>
@include('pdf.testata')
<h1>Dove fanno lezione le classi</h1>
@foreach ($classi->groupBy(fn ($c) => (string) $c->sede)->sortKeys() as $sede => $gruppo)
@if ($sede !== '')<h2>{{ $sede }}</h2>@endif
<table class="dati classi"><thead><tr><th>Classe</th><th>Aula</th>@if ($conPiano)<th>Piano</th>@endif</tr></thead><tbody>
@foreach ($gruppo as $c)<tr><td><strong>{{ $c->nome }}</strong></td><td>{{ $c->aula?->nome ?? (in_array($c->id, $itineranti ?? []) ? 'Aule per materia, vedi orario' : 'Da assegnare') }}</td>@if ($conPiano)<td>{{ $c->aula?->spazio?->piano->nome_completo }}</td>@endif</tr>@endforeach</tbody></table>
@endforeach
</x-pdf>
