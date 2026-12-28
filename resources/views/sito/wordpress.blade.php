@php
    $x = \App\Services\SitoAperto::xml(...);
    // Un testo dentro CDATA non può contenere la sua chiusura.
    $cdata = fn (?string $t) => '<![CDATA['.str_replace(']]>', ']]]]><![CDATA[>', \App\Services\SitoAperto::xml($t)).']]>';
    $slug = fn (string $t) => \Illuminate\Support\Str::slug($t);
@endphp
{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wfw="http://wellformedweb.org/CommentAPI/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">
<channel>
<title>{{ $x(impostazione('istituto_nome', 'La nostra scuola')) }}</title><link>{{ url('/') }}</link><description></description><language>it-IT</language><wp:wxr_version>1.2</wp:wxr_version><wp:base_site_url>{{ url('/') }}</wp:base_site_url><wp:base_blog_url>{{ url('/') }}</wp:base_blog_url>
<wp:author><wp:author_id>1</wp:author_id><wp:author_login>scuola</wp:author_login><wp:author_email></wp:author_email><wp:author_display_name>Scuola</wp:author_display_name><wp:author_first_name></wp:author_first_name><wp:author_last_name></wp:author_last_name></wp:author>
@foreach ($categorie as $n => $c)
<wp:category><wp:term_id>{{ $n + 1 }}</wp:term_id><wp:category_nicename>{{ $slug($c) }}</wp:category_nicename><wp:category_parent></wp:category_parent><wp:cat_name>{!! $cdata($c) !!}</wp:cat_name></wp:category>
@endforeach
@foreach ($etichette as $n => $c)
<wp:tag><wp:term_id>{{ 10000 + $n }}</wp:term_id><wp:tag_slug>{{ $slug($c) }}</wp:tag_slug><wp:tag_name>{!! $cdata($c) !!}</wp:tag_name></wp:tag>
@endforeach
@foreach ($voci as $v)
<item><title>{{ $x($v['titolo']) }}</title><link>{{ $v['url'] }}</link><pubDate>{{ $v['data']?->toRssString() }}</pubDate><dc:creator>scuola</dc:creator><guid isPermaLink="false">{{ $v['url'] }}</guid><description></description>
<content:encoded>{!! $cdata($v['testo']) !!}</content:encoded><excerpt:encoded>{!! $cdata($v['sommario']) !!}</excerpt:encoded>
<wp:post_id>{{ $v['id'] }}</wp:post_id><wp:post_date>{{ $v['data']?->format('Y-m-d H:i:s') }}</wp:post_date><wp:post_date_gmt>{{ $v['data']?->copy()->utc()->format('Y-m-d H:i:s') }}</wp:post_date_gmt><wp:comment_status>closed</wp:comment_status><wp:ping_status>closed</wp:ping_status><wp:post_name>{{ $v['slug'] }}</wp:post_name><wp:status>{{ $v['stato'] }}</wp:status><wp:post_parent>{{ $v['padre'] }}</wp:post_parent><wp:menu_order>0</wp:menu_order><wp:post_type>{{ $v['tipo'] }}</wp:post_type><wp:post_password></wp:post_password><wp:is_sticky>0</wp:is_sticky>
@if (isset($v['file']))
<wp:attachment_url>{{ $v['file'] }}</wp:attachment_url>
@endif
@if (! empty($v['descrizione']))
<wp:postmeta><wp:meta_key>_wp_attachment_image_alt</wp:meta_key><wp:meta_value>{!! $cdata($v['descrizione']) !!}</wp:meta_value></wp:postmeta>
@endif
@if ($v['copertina'])
<wp:postmeta><wp:meta_key>_thumbnail_id</wp:meta_key><wp:meta_value>{{ $v['copertina'] }}</wp:meta_value></wp:postmeta>
@endif
@foreach ($v['categorie'] as $c)
<category domain="category" nicename="{{ $slug($c) }}">{!! $cdata($c) !!}</category>
@endforeach
@foreach ($v['etichette'] as $c)
<category domain="post_tag" nicename="{{ $slug($c) }}">{!! $cdata($c) !!}</category>
@endforeach
</item>
@endforeach
</channel>
</rss>
