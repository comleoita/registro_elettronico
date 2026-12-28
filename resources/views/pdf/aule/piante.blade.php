<x-pdf titolo="Planimetrie">
<style>@page { margin: 12mm 14mm; } h1 { font-size: 20pt; margin: 0 0 2mm; } .sotto { text-align: center; margin: 0 0 4mm; font-size: 11pt; } .foto { text-align: center; } .nota { text-align: center; margin: 3mm 0 0; font-size: 8pt; }</style>
@foreach ($pagine as $p)
<h1>{{ $p['piano']->nome_completo }}</h1><p class="sotto">{{ impostazione('istituto_nome') }}, anno scolastico {{ anno_corrente()?->nome }}</p>
<div class="foto"><img src="{{ $p['immagine'] }}" style="width: {{ $p['w'] }}mm; height: {{ $p['h'] }}mm"></div>
<p class="nota">Questa pianta serve a orientarsi nella scuola. Non sostituisce le planimetrie di evacuazione.@if ($p['piano']->edificio->mappa)<br>Perimetro ricavato dalla mappa catastale: {{ \App\Services\Aule\Catasto::FONTE }}.@endif</p>
@if (! $loop->last)<div class="salto"></div>@endif
@endforeach
</x-pdf>
