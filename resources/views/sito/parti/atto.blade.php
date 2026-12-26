<dl class="sito-dati">
    <dt>Pubblicato il</dt><dd>{{ $c->data->format('d/m/Y') }}</dd>
    @if ($c->al)<dt>Fino al</dt><dd>{{ $c->al->format('d/m/Y') }}</dd>@endif
    @if ($x = $c->dato('protocollo'))<dt>Protocollo</dt><dd>{{ $x }}@if ($c->dato('protocollo_data')) del {{ \Illuminate\Support\Carbon::parse($c->dato('protocollo_data'))->format('d/m/Y') }}@endif</dd>@endif
    @if ($x = $c->dato('licenza'))<dt>Licenza</dt><dd>{{ $x }}</dd>@endif
</dl>
