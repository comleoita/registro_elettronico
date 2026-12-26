@props(['url', 'metodo' => 'post', 'conferma' => null, 'classe' => 'btn btn-outline-primary btn-xs', 'dati' => []])
<form method="post" action="{{ $url }}" class="d-inline" @if ($conferma) data-conferma="{{ $conferma }}" @endif>
    @csrf @if ($metodo !== 'post') @method($metodo) @endif
    @foreach ($dati as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <button class="{{ $classe }}" {{ $attributes }}>{{ $slot }}</button>
</form>
