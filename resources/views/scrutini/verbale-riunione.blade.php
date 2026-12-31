{{-- Con una riunione collegata il verbale è quello della riunione: qui si dice a che punto è. --}}
@php
    $vede = $riunione->vede(auth()->user());
    $mancano = $riunione->partecipanti->filter(fn ($p) => $p->deve_firmare && ! $p->firmata_il)->pluck('nome');
@endphp
@if ($riunione->stato === 'terminata')<x-protocollo :di="$riunione" :tipi="['verbale']" />
@else<div class="alert alert-info"><p class="mb-0">@if ($riunione->stato === 'in_firma')<strong>Verbale da firmare.</strong> {{ $mancano->count() === 1 ? 'Manca la firma di' : 'Mancano le firme di' }} {{ $mancano->join(', ', ' e ') }}.@else<strong>Verbale da chiudere.</strong> Si completa nella riunione del Consiglio.@endif @if (modulo('protocollo'))Appena è firmato, il verbale prende da solo il numero di protocollo.@endif @if ($vede)<a href="{{ route('riunioni.show', $riunione) }}">Apri la riunione</a>@endif</p></div>@endif
