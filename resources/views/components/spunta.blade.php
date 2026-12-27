@props(['nome', 'etichetta', 'valore' => false, 'val' => '1', 'col' => 'col-md-6', 'aiuto' => null])
@php($id = 'x-'.str_replace(['[', ']'], '-', $nome).'-'.\Illuminate\Support\Str::random(5))
<div class="{{ $col }}"><div class="form-check mt-0">
    <input type="checkbox" name="{{ $nome }}" id="{{ $id }}" value="{{ $val }}" @checked($valore) {{ $attributes }}>
    <label for="{{ $id }}">{{ $etichetta }}</label>
    @if ($aiuto)<small class="form-text">{{ $aiuto }}</small>@endif
</div></div>
