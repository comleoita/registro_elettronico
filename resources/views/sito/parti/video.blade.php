@php(preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{6,20})#i', $url, $y))
@php(preg_match('#vimeo\.com/(?:video/)?(\d+)#i', $url, $v))
@if ($y || $v)<div class="sito-video"><button type="button" class="btn btn-primary" data-titolo="Video{{ isset($c) ? ': '.$c->titolo : '' }}" data-video="{{ $y ? 'https://www.youtube-nocookie.com/embed/'.$y[1] : 'https://player.vimeo.com/video/'.$v[1].'?dnt=1' }}">Guarda il video</button><p class="small mb-0">Il video arriva da {{ $y ? 'YouTube' : 'Vimeo' }}, che può raccogliere dati sulla visita. <a href="{{ $url }}">Aprilo sul loro sito</a>.</p></div>
@else<p><a class="btn btn-outline-primary" href="{{ $url }}">Guarda il video</a></p>@endif
