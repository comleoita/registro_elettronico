<x-pdf :titolo="$titolo">@include('pdf.testata')<h1>{{ $titolo }}</h1>
<table class="dati"><thead><tr>@foreach ($colonne as $c)<th>{{ $c }}</th>@endforeach</tr></thead><tbody>@foreach ($righe as $r)<tr>@foreach ($r as $v)<td>{{ $v }}</td>@endforeach</tr>@endforeach</tbody></table><p class="nota">Totale: {{ count($righe) }}</p></x-pdf>
