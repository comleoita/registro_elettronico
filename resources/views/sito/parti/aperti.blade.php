{{-- Indirizzi da dare ad altri programmi: usati nella pagina pubblica e in Esporta. --}}
@php
    use App\Services\SitoAperto;
    $gruppi = [
        'Feed RSS' => ['Tutte le novità' => route('sito.feed')] + collect(SitoAperto::FEED)->reject(fn ($n, $k) => $k === 'trasparenza' && ! modulo('protocollo'))->mapWithKeys(fn ($n, $k) => [$n => route('sito.feed.uno', $k)])->all(),
        'Calendario degli eventi (iCalendar)' => ['Eventi' => route('sito.calendario')],
        'Dati in formato JSON' => collect(SitoAperto::DATI)->reject(fn ($n, $k) => $k === 'trasparenza' && ! modulo('protocollo'))->mapWithKeys(fn ($n, $k) => [$n => route('sito.dati.json', $k)])->all(),
        'Per i motori di ricerca' => ['Mappa del sito' => route('sito.mappa')],
    ];
@endphp
@foreach ($gruppi as $titolo => $righe)<section class="sito-sezione mb-4"><h2 class="h5">{{ $titolo }}</h2><dl class="mb-0">@foreach ($righe as $n => $url)<dt>{{ $n }}</dt><dd class="text-break"><a href="{{ $url }}">{{ $url }}</a></dd>@endforeach</dl></section>@endforeach
