@props(['nome', 'etichetta', 'opzioni' => [], 'valore' => null, 'vuoto' => null, 'col' => 'col-md-6', 'aiuto' => null])
@php
    $id = 's-'.str_replace(['[', ']'], '-', $nome).'-'.\Illuminate\Support\Str::random(4);
    $multipla = $attributes->has('multiple');
    $scelti = array_map('strval', \Illuminate\Support\Arr::wrap(old(str_replace(['[]', '[', ']'], ['', '.', ''], $nome), $valore)));
@endphp
<div class="{{ $col }}"><div class="form-group"><div class="select-wrapper">
    <label class="active" for="{{ $id }}">{{ $etichetta }}@if ($attributes->get('required')) *@endif</label>
    <select name="{{ $nome }}" id="{{ $id }}" {{ $attributes->class(['scelta-multipla' => $multipla]) }}>
        @if ($vuoto !== null)<option value="">{{ $vuoto }}</option>@endif
        @foreach ($opzioni as $k => $n)<option value="{{ $k }}" @selected(in_array((string) $k, $scelti, true))>{{ $n }}</option>@endforeach
    </select>
    @if ($aiuto)<small class="form-text">{{ $aiuto }}</small>@endif
</div></div></div>
