@props(['nome', 'etichetta', 'da', 'valore' => null, 'aiuto' => null, 'col' => 'col-12'])
{{-- Sceglie un'immagine dalla raccolta indicata da "da" (vedi registro.js). --}}
@php
    $valore = old(str_replace(['[', ']'], ['.', ''], $nome), $valore);
    $miniature = substr(route('sito.miniatura', 0, false), 0, -1);
@endphp
<div class="{{ $col }}"><div class="scelta-immagine" role="group" aria-label="{{ $etichetta }}" data-scegli="{{ $da }}" data-miniature="{{ $miniature }}">
    <span class="nome">{{ $etichetta }}</span>
    <input type="hidden" name="{{ $nome }}" value="{{ $valore }}">
    <img @if ($valore) src="{{ $miniature.$valore }}" @else hidden @endif alt="Immagine scelta">
    <div class="d-flex gap-2"><button type="button" class="btn btn-outline-primary btn-xs" data-apri>Scegli</button><button type="button" class="btn btn-outline-danger btn-xs" data-togli @if (! $valore) hidden @endif>Togli</button></div>
    @if ($aiuto)<small class="form-text">{{ $aiuto }}</small>@endif
</div></div>
