<dl class="sito-numeri">@foreach ($numeri as $n => $v)<div><dt>{{ $n }}</dt><dd>{{ number_format($v, 0, ',', '.') }}</dd></div>@endforeach</dl>
