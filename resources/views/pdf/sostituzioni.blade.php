@php
    // In A4 tutto è ridotto in proporzione all'A3 e non serve la colonna delle firme.
    $a4 ??= false;
    $pt = fn (float $n) => round($n * ($a4 ? .72 : 1), 1).'pt';
    $fogli = $a4 ? $q->fogli(780, 930) : $q->fogli();
    $larghe = $a4 ? [18, 17, 32, 33] : [15, 14, 23, 25, 23];
@endphp
<x-pdf :titolo="'Sostituzioni del '.$q->data->format('d/m/Y')">@include('pdf.testata')
<style>.so { border: 2pt solid #000; } .so td, .so th { border: .8pt solid #333; padding: {{ $pt(7) }} {{ $pt(8) }}; font-size: {{ $pt(14) }}; text-align: left; vertical-align: middle; } .so th { font-size: {{ $pt(12) }}; } .so tr { page-break-inside: avoid; } .so .prima td { border-top: 2.5pt solid #000; } .so td.ora { text-align: center; border-right: 2.5pt solid #000; } .ora b { font-size: {{ $pt(34) }}; line-height: 1; } .ora.corta b { font-size: {{ $pt(18) }}; } .ora span { font-size: {{ $pt(10) }}; white-space: nowrap; } h1 { font-size: {{ $pt(22) }}; }</style>
<h1>Sostituzioni di {{ $q->data->translatedFormat('l j F Y') }}</h1>
@forelse ($fogli as $gruppi)
<table @class(['so', 'salto' => ! $loop->last])><thead><tr><th style="width:{{ $larghe[0] }}%">Ora</th><th style="width:{{ $larghe[1] }}%">Classe</th><th style="width:{{ $larghe[2] }}%">Aula o laboratorio</th><th style="width:{{ $larghe[3] }}%">Docente che sostituisce</th>@unless ($a4)<th style="width:{{ $larghe[4] }}%">Firma per presa visione</th>@endunless</tr></thead><tbody>
@foreach ($gruppi as $righe)@foreach ($righe as $r)<tr @class(['prima' => $loop->first])>@if ($loop->first)<td rowspan="{{ count($righe) }}" @class(['ora', 'corta' => count($righe) === 1])><b>{{ $r->ora }}ª</b>@if ($o = $ore->get($r->ora))<br><span>{{ $o->inizio }}-{{ $o->fine }}</span>@endif</td>@endif <td><b>{{ $r->nome }}</b></td><td>{{ $r->locale ?? '' }}</td><td>{{ $r->supplenza->supplente->nominativo }}</td>@unless ($a4)<td></td>@endunless</tr>@endforeach @endforeach
</tbody></table>
@empty
<p class="c" style="font-size:{{ $pt(14) }}">Nessuna sostituzione.</p>
@endforelse
@if ($q->variazioni->isNotEmpty())<h2 style="font-size:{{ $pt(16) }}">Entrate posticipate e uscite anticipate</h2><table class="so"><tbody>@foreach ($q->variazioni as $v)<tr><td style="width:20%"><b>{{ $v->classe->nome }}</b></td><td>{{ $v->testo }}</td></tr>@endforeach</tbody></table>@endif
</x-pdf>
