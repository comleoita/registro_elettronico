@php($fogli = $q->fogli())
<x-pdf :titolo="'Sostituzioni del '.$q->data->format('d/m/Y')">@include('pdf.testata')
<style>.so { border: 2pt solid #000; } .so td, .so th { border: .8pt solid #333; padding: 7pt 8pt; font-size: 14pt; text-align: left; vertical-align: middle; } .so th { font-size: 12pt; } .so tr { page-break-inside: avoid; } .so .prima td { border-top: 2.5pt solid #000; } .so td.ora { text-align: center; border-right: 2.5pt solid #000; } .ora b { font-size: 34pt; line-height: 1; } .ora.corta b { font-size: 18pt; } .ora span { font-size: 10pt; white-space: nowrap; } h1 { font-size: 22pt; }</style>
<h1>Sostituzioni di {{ $q->data->translatedFormat('l j F Y') }}</h1>
@forelse ($fogli as $gruppi)
<table @class(['so', 'salto' => ! $loop->last])><thead><tr><th style="width:15%">Ora</th><th style="width:14%">Classe</th><th style="width:23%">Aula o laboratorio</th><th style="width:25%">Docente che sostituisce</th><th style="width:23%">Firma per presa visione</th></tr></thead><tbody>
@foreach ($gruppi as $righe)@foreach ($righe as $r)<tr @class(['prima' => $loop->first])>@if ($loop->first)<td rowspan="{{ count($righe) }}" @class(['ora', 'corta' => count($righe) === 1])><b>{{ $r->ora }}ª</b>@if ($o = $ore->get($r->ora))<br><span>{{ $o->inizio }}-{{ $o->fine }}</span>@endif</td>@endif <td><b>{{ $r->nome }}</b></td><td>{{ $r->locale ?? '' }}</td><td>{{ $r->supplenza->supplente->nominativo }}</td><td></td></tr>@endforeach @endforeach
</tbody></table>
@empty
<p class="c" style="font-size:14pt">Nessuna sostituzione.</p>
@endforelse
@if ($q->variazioni->isNotEmpty())<h2 style="font-size:16pt">Entrate posticipate e uscite anticipate</h2><table class="so"><tbody>@foreach ($q->variazioni as $v)<tr><td style="width:20%"><b>{{ $v->classe->nome }}</b></td><td>{{ $v->testo }}</td></tr>@endforeach</tbody></table>@endif
</x-pdf>
