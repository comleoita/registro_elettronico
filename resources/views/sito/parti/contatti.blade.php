<dl class="sito-dati">
    @if ($x = $c->dato('telefono'))<dt>Telefono</dt><dd><a href="tel:{{ preg_replace('/[^\d+]/', '', $x) }}">{{ $x }}</a></dd>@endif
    @if ($x = $c->dato('email'))<dt>Email</dt><dd><a href="mailto:{{ $x }}">{{ $x }}</a></dd>@endif
    @if ($x = $c->dato('pec'))<dt>PEC</dt><dd><a href="mailto:{{ $x }}">{{ $x }}</a></dd>@endif
</dl>
