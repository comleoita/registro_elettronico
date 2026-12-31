@php
    $lettore = \App\Support\VideoEsterno::lettore($url);
    $nome ??= isset($c) ? $c->titolo : '';
@endphp
@if ($lettore)<div class="sito-video">@if ($nome !== '' && ! isset($c))<p class="fw-semibold">{{ $nome }}</p>@endif<button type="button" class="btn btn-primary" data-titolo="Video{{ $nome !== '' ? ': '.$nome : '' }}" data-video="{{ $lettore['src'] }}">Guarda il video</button><p class="small mb-0">Il video arriva da {{ $lettore['servizio'] }}, che può raccogliere dati sulla visita. <a href="{{ $url }}">Aprilo sul loro sito</a>.</p></div>
@else<p><a class="btn btn-outline-primary" href="{{ $url }}">Guarda il video</a></p>@endif
