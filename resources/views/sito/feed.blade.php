@php($x = \App\Services\SitoAperto::xml(...))
{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><title>{{ $x(impostazione('istituto_nome', 'La nostra scuola').': '.$nome) }}</title><link>{{ url('/') }}</link><description>{{ $x($nome) }}</description><language>it</language><atom:link href="{{ url()->current() }}" rel="self" type="application/rss+xml" />@if ($voci->isNotEmpty())<lastBuildDate>{{ $voci->first()['data']->toRssString() }}</lastBuildDate>@endif

@foreach ($voci as $v)
<item><title>{{ $x($v['titolo']) }}</title><link>{{ $v['url'] }}</link><guid isPermaLink="{{ isset($v['id']) ? 'false' : 'true' }}">{{ $v['id'] ?? $v['url'] }}</guid><pubDate>{{ $v['data']->toRssString() }}</pubDate><description>{{ $x($v['sommario']) }}</description>@foreach ($v['categorie'] as $c)<category>{{ $x($c) }}</category>@endforeach @if ($v['testo'])<content:encoded>{{ $x($v['testo']) }}</content:encoded>@endif @if ($v['immagine'])<enclosure url="{{ url($v['immagine']->indirizzo) }}" length="{{ (int) $v['immagine']->dimensione }}" type="{{ $v['immagine']->mime }}" />@endif</item>
@endforeach
</channel></rss>
