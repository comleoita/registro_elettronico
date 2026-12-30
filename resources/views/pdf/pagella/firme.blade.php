<p style="margin:8pt 0 16pt">{{ $comune ?: '____________________' }}, lì {{ $data }}</p>
<table class="f"><tr><td style="width:36%">@if ($genitore ?? true)<div class="s">Il/I genitore/i o chi ne fa le veci</div>@endif</td><td></td><td style="width:36%;text-align:right"><strong>{{ $dirigente ?: ' ' }}</strong><div class="s">Il Dirigente scolastico (1)</div></td></tr></table>
