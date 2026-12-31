<x-pdf :titolo="'Presenze del '.$s->data->format('d/m/Y')">@include('pdf.testata')
<style>.so { border: 2pt solid #000; } .so td, .so th { border: .8pt solid #333; padding: 8pt; font-size: 14pt; text-align: left; vertical-align: middle; } .so th { font-size: 12pt; } .so tr { page-break-inside: avoid; } h1 { font-size: 22pt; } h2 { font-size: 16pt; text-align: center; }</style>
@php($pagine = $fogli->map(fn ($r, $sede) => ['Docenti in servizio'.($sede !== '' ? ': '.$sede : ''), 'Ore di lezione', $r->map(fn ($x) => [$x->nome, $x->ore->map(fn ($o) => $o.'ª')->join(', ')])])->values()->when($ata->isNotEmpty(), fn ($c) => $c->push(['Personale ATA', 'Ruolo', $ata->map(fn ($u) => [$u->nominativo, $u->ruolo->etichetta()])])))
@forelse ($pagine as [$titolo, $colonna, $righe])
<div @class(['salto' => ! $loop->last])><h1>Firma di presenza, {{ $s->data->translatedFormat('l j F Y') }}</h1><h2>{{ $titolo }}</h2>
<table class="so"><thead><tr><th style="width:34%">Cognome e nome</th><th style="width:20%">{{ $colonna }}</th><th style="width:14%">Ora di arrivo</th><th style="width:32%">Firma</th></tr></thead><tbody>
@foreach ($righe as [$nome, $dato])<tr><td><b>{{ $nome }}</b></td><td>{{ $dato }}</td><td></td><td></td></tr>@endforeach
</tbody></table></div>
@empty
<h1>Firma di presenza, {{ $s->data->translatedFormat('l j F Y') }}</h1><p class="c" style="font-size:14pt">Nessuna lezione in orario in questo giorno.</p>
@endforelse
</x-pdf>
