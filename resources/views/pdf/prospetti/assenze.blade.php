<x-pdf :titolo="'Assenze '.$classe->nome">
<style>
@page { margin: 8mm 8mm 9mm; }
.testata { margin-bottom: 4pt; } .testata .emblema { height: 28pt; } .testata .ministero { height: 11pt; } .testata .nome { font-size: 10pt; }
h1 { font-size: 11pt; margin: 3pt 0 5pt; }
table.griglia th, table.griglia td { border: .5pt solid #777; padding: 0; text-align: center; font-size: 6.5pt; line-height: .95; height: 9.5pt; }
table.griglia th { background: #e8f0f9; } table.griglia .chi { text-align: left; padding: 0 2pt; width: 150pt; font-weight: normal; }
table.griglia .chiuso { background: #dcdcdc; } table.griglia .tot { width: 17pt; font-weight: bold; } table.griglia tr { page-break-inside: avoid; }
</style>
@include('pdf.testata')
<h1>Assenze della classe {{ $classe->nome }} - {{ $titolo }}</h1>
<table class="griglia">
    <thead><tr><th class="chi">Studente</th>
        @foreach ($giorni as $g)<th @class(['chiuso' => $g['chiusura'] !== null])>{{ mb_substr(config('registro.giorni')[$g['data']->dayOfWeekIso], 0, 2) }}<br>{{ $g['data']->day }}</th>@endforeach
        @foreach ($sigle as $s)<th class="tot">Tot.<br>{{ $s }}</th>@endforeach
    </tr></thead>
    <tbody>
    @foreach ($righe as $r)
        <tr><td class="chi">{{ $r['alunno']->nominativo }}</td>
            @foreach ($r['celle'] as $d => $c)<td @class(['chiuso' => $giorni[$d]['chiusura'] !== null])>{{ $c }}</td>@endforeach
            @foreach ($r['totali'] as $n)<td class="tot">{{ $n ?: '' }}</td>@endforeach
        </tr>
    @endforeach
    </tbody>
</table>
<p class="nota">@foreach ($legenda as $s => $n)<strong>{{ $s }}</strong> {{ $n }}{{ $loop->last ? '.' : '; ' }} @endforeach Casella vuota: presente o non compilato. Stampato il {{ now()->format('d/m/Y') }}.</p>
</x-pdf>
