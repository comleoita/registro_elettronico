{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($indirizzi as [$url, $data])
<url><loc>{{ $url }}</loc>@if ($data)<lastmod>{{ $data->toIso8601String() }}</lastmod>@endif</url>
@endforeach
</urlset>
