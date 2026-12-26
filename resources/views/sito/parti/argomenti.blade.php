<ul class="sito-chip" data-element="topic-list">@foreach ($argomenti as $x)<li><a href="{{ $x->url }}">{{ $x->nome }}</a></li>@endforeach</ul>
