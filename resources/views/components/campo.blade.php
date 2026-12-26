@props(['nome', 'etichetta', 'tipo' => 'text', 'valore' => null, 'aiuto' => null, 'col' => 'col-md-6'])
@php
    $id = 'c-'.str_replace(['[', ']', '.'], '-', $nome).'-'.\Illuminate\Support\Str::random(4);
    $chiave = str_replace(['[', ']'], ['.', ''], $nome);
    $valore = $valore instanceof \DateTimeInterface ? $valore->format('Y-m-d') : $valore;
@endphp
<div class="{{ $col }}"><div class="form-group">
    <label class="active" for="{{ $id }}">{{ $etichetta }}@if ($attributes->get('required')) *@endif</label>
    <input type="{{ $tipo }}" name="{{ $nome }}" id="{{ $id }}" value="{{ $tipo === 'password' ? '' : old($chiave, $valore) }}" {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($chiave)]) }}>
    @if ($aiuto)<small class="form-text">{{ $aiuto }}</small>@endif
</div></div>
