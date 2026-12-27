@props(['di', 'tipi' => [], 'fase' => ''])
{{-- Numeri di protocollo di un documento del registro. "tipi": quelli che il documento può avere adesso; chi gestisce il protocollo può assegnarli da qui. --}}
@php
    $u = auth()->user();
    $numeri = $di->protocolli()->when($fase !== '', fn ($q) => $q->where('fase', $fase))->when($tipi, fn ($q) => $q->whereIn('tipo', $tipi))->with(['soggetti', 'assegnazioni', 'origine'])->limit(6)->get()->sortBy('id');
    $mancano = $u->gestisceProtocollo() ? array_diff($tipi, $numeri->pluck('tipo')->all()) : [];
@endphp
@if ($numeri->isNotEmpty() || $mancano)
<p class="protocollo-numeri">
    @foreach ($numeri as $r)<span>@if ($numeri->count() > 1 || $mancano || count($tipi) > 1)<small>{{ $r->tipo_documento }}</small> @endif @if (modulo('protocollo') && $u->personale() && $r->vede($u))<a href="{{ route('protocollo.show', $r) }}">{{ $r->estremi }}</a>@elseif (modulo('protocollo') && $r->riguarda($u))<a href="{{ route('protocollo.ricevuta', $r) }}">{{ $r->estremi }}</a>@else{{ $r->estremi }}@endif</span>@endforeach
    @foreach ($mancano as $t)<x-azione :url="route('protocollo.attese.documento', [$t, $di->id])" :dati="['fase' => $fase]" classe="btn btn-outline-primary btn-xs">Protocolla{{ count($tipi) > 1 ? ': '.mb_strtolower(config("protocollo.tipi.$t.breve") ?? config("protocollo.tipi.$t.nome")) : '' }}</x-azione>@endforeach
</p>
@endif
