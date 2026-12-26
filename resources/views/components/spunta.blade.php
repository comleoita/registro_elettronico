@props(['nome', 'etichetta', 'valore' => false, 'val' => '1', 'col' => 'col-md-6'])
@php($id = 'x-'.str_replace(['[', ']'], '-', $nome).'-'.\Illuminate\Support\Str::random(5))
<div class="{{ $col }}"><div class="form-check mt-0">
    <input type="checkbox" name="{{ $nome }}" id="{{ $id }}" value="{{ $val }}" @checked($valore) {{ $attributes }}>
    <label for="{{ $id }}">{{ $etichetta }}</label>
</div></div>
