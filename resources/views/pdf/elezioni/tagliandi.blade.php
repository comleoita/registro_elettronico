{{-- Tagliandi vuoti da ritagliare: la commissione scrive a mano il codice. Riempiono il foglio, un solo foglio per volta. --}}
@php
    $margine = 8; // spazio che le stampanti lasciano bianco
    $w = ($largo - 2 * $margine) / $colonne;
    $h = ($alto - 2 * $margine) / $righe;
    $l = impostazione('istituto_logo');
    $logo = $l && \Illuminate\Support\Facades\Storage::exists($l) ? 'data:'.\Illuminate\Support\Facades\Storage::mimeType($l).';base64,'.base64_encode(\Illuminate\Support\Facades\Storage::get($l)) : null;
    $quando = $e->apre->isSameDay($e->chiude) ? 'del '.$e->apre->format('d/m/Y') : 'dal '.$e->apre->format('d/m/Y').' al '.$e->chiude->format('d/m/Y');
@endphp
<x-pdf titolo="Schede monouso"><style>
@page { margin: 0; } body { margin: 0; }
.taglio { position: absolute; background: none; } .taglio.v { width: 0; border-left: .6pt dashed #777; } .taglio.o { height: 0; border-top: .6pt dashed #777; }
.tagliando { position: absolute; text-align: center; overflow: hidden; line-height: 1.15; }
.tagliando img { height: 28pt; max-width: 70pt; margin: 0 4pt; vertical-align: top; }
.tagliando div { margin-top: 2.5pt; } .scuola { font-size: 7pt; } .tagliando .elezioni { font-size: {{ strlen($quando) > 20 ? 10 : 12.5 }}pt; font-weight: bold; margin-top: 4pt; white-space: nowrap; } .nome-elezione { font-size: 8.5pt; }
.tagliando .puntini { font-size: 14pt; margin: 0; white-space: nowrap; } .tagliando .urna { font-size: 7pt; font-style: italic; margin-top: 4pt; }
</style>
@for ($c = 0; $c <= $colonne; $c++)<div class="taglio v" style="left:{{ $margine + $c * $w }}mm;top:{{ $margine / 2 }}mm;height:{{ $alto - $margine }}mm"></div>@endfor
@for ($r = 0; $r <= $righe; $r++)<div class="taglio o" style="top:{{ $margine + $r * $h }}mm;left:{{ $margine / 2 }}mm;width:{{ $largo - $margine }}mm"></div>@endfor
@for ($r = 0; $r < $righe; $r++) @for ($c = 0; $c < $colonne; $c++)
<div class="tagliando" style="left:{{ $margine + $c * $w + 5 }}mm;top:{{ $margine + $r * $h + 4 }}mm;width:{{ $w - 10 }}mm;height:{{ $h - 18 }}mm">
    <img src="{{ resource_path('stampe/emblema.png') }}" alt="">@if ($logo)<img src="{{ $logo }}" alt="">@endif
    <div class="scuola">{{ \Illuminate\Support\Str::limit(impostazione('istituto_nome', 'Istituto scolastico'), 90) }}</div>
    <div class="elezioni">ELEZIONI {{ $quando }}</div><div class="nome-elezione">{{ \Illuminate\Support\Str::limit($e->titolo, 80) }}</div>
</div>
{{-- In basso, sempre alla stessa altezza: resta spazio per scrivere sopra i puntini. --}}
<div class="tagliando" style="left:{{ $margine + $c * $w + 5 }}mm;top:{{ $margine + ($r + 1) * $h - 14 }}mm;width:{{ $w - 10 }}mm;height:12mm">
    <div class="puntini">{{ $aVoce ? str_repeat('.', 30).' - '.str_repeat('.', 14) : str_repeat('.', 21).' - '.str_repeat('.', 21) }}</div>
    <div class="urna">Inserisci questo codice nell'urna</div>
</div>
@endfor @endfor
</x-pdf>
