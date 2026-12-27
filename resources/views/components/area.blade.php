@props(['nome', 'etichetta', 'valore' => null, 'righe' => 3, 'aiuto' => null, 'col' => 'col-12'])
@php
    $id = 'a-'.str_replace(['[', ']'], '-', $nome).'-'.\Illuminate\Support\Str::random(4);
    // Nei documenti del registro le immagini restano riservate a chi legge il documento.
    if ($attributes->has('data-editor') && ! $attributes->has('data-senza-immagini') && ! $attributes->has('data-carica') && app(\App\Services\ImmaginiTesto::class)->puoCaricare(auth()->user())) {
        $attributes = $attributes->merge(['data-carica' => route('immagini-testo.carica')] + (auth()->user()->gestisceSito() ? ['data-raccolta' => route('gestione-sito.scegli'), 'data-copia' => route('immagini-testo.raccolta')] : []));
    }
    if ($attributes->has('data-carica')) {
        $attributes = $attributes->merge(['data-scarica' => route('immagini-testo.scarica')]);
    }
@endphp
<div class="{{ $col }}"><div class="form-group">
    <label class="active" for="{{ $id }}">{{ $etichetta }}@if ($attributes->get('required')) *@endif</label>
    <textarea name="{{ $nome }}" id="{{ $id }}" rows="{{ $righe }}" {{ $attributes->class(['form-control']) }}>{{ old(str_replace(['[', ']'], ['.', ''], $nome), $valore) }}</textarea>
    @if ($aiuto)<small class="form-text">{{ $aiuto }}</small>@endif
</div></div>
