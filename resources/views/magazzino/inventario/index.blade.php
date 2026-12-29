@use('App\Models\Magazzino\Bene')
@use('App\Services\Magazzino')
@php
    $aperti = $registri->whereNull('chiuso_il');
    $chiusi = $registri->whereNotNull('chiuso_il');
    $fra = today()->addMonths(6);
@endphp
<x-layout titolo="Inventario" :percorso="['Magazzino' => route('magazzino.index')]">
    <x-slot:azioni>@can('tiene-inventario')<a class="btn btn-primary btn-sm" href="{{ route('magazzino.inventario.iscrivi') }}">Iscrivi un bene</a> @endcan<a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.ricognizioni.index') }}">Ricognizioni</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.discarichi.index') }}">Discarichi</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.situazione') }}">Situazione patrimoniale</a></x-slot:azioni>
    @if (! $dsga)<div class="alert alert-warning">Nessuno ha l'incarico di DSGA: gli inventari li tiene il DSGA. @can('dirigenza')<a href="{{ route('incarichi.index', ['tipo' => 'dsga']) }}">Vai agli incarichi</a>@else Chiedi al dirigente di assegnarlo.@endcan</div>@endif
    @foreach (['ricognizione' => 'La ricognizione dei beni (ogni 5 anni)', 'rinnovo' => 'Il rinnovo degli inventari (ogni 10 anni)'] as $k => $nome)
        @if ($scadenze[$k] && $scadenze[$k]->lt($fra))<div class="alert alert-warning">{{ $nome }} {{ $scadenze[$k]->lt(today()) ? 'è scaduta' : 'scade' }} il @giorno($scadenze[$k]). <a href="{{ route('magazzino.inventario.ricognizioni.index') }}">Vai alle ricognizioni</a></div>@endif
    @endforeach
    @if ($segnalazioni)<div class="alert alert-info">{{ $segnalazioni === 1 ? 'Una segnalazione' : "$segnalazioni segnalazioni" }} dai plessi da vedere. <a href="{{ route('magazzino.inventario.segnalazioni.index') }}">Apri</a></div>@endif
    @if ($daIscrivere)<div class="alert alert-warning">{{ $daIscrivere === 1 ? 'Un bene del magazzino vale' : "$daIscrivere beni del magazzino valgono" }} più di {{ Bene::SOGLIA }} euro e non {{ $daIscrivere === 1 ? 'è iscritto' : 'sono iscritti' }}. <a href="{{ route('magazzino.beni.index', ['mostra' => 'inventario']) }}">Vedi quali</a></div>@endif

    <x-scheda titolo="Registri"><x-tabella :colonne="['Inventario', 'Beni', 'Valore']" vuoto="Ancora nessun bene iscritto. Il registro di una categoria nasce con il primo bene.">
        @foreach ($aperti as $r)<tr><td><a href="{{ route('magazzino.inventario.registro', $r) }}">{{ $r->nome }}</a></td><td>{{ $situazione[$r->id]['beni'] ?? 0 }}</td><td class="text-nowrap">{{ Magazzino::euro($situazione[$r->id]['fine'] ?? 0) }}</td></tr>@endforeach
    </x-tabella>
    <p class="small text-secondary mb-0">Prossima ricognizione: {{ $scadenze['ricognizione']?->format('d/m/Y') ?? 'da definire' }}. Prossimo rinnovo: {{ $scadenze['rinnovo']?->format('d/m/Y') ?? 'da definire' }}.</p></x-scheda>

    @if ($chiusi->isNotEmpty())<details class="scheda pannello"><summary class="h5 mb-0">Registri chiusi ({{ $chiusi->count() }})</summary><ul class="da-fare pt-3">@foreach ($chiusi as $r)<li><a href="{{ route('magazzino.inventario.registro', $r) }}">{{ $r->nome }}</a>, chiuso il @giorno($r->chiuso_il)</li>@endforeach</ul></details>@endif

    <p class="d-flex flex-wrap gap-3"><a href="{{ route('magazzino.inventario.segnalazioni.index') }}">Segnalazioni dai plessi</a>@can('tiene-inventario')<a href="{{ route('magazzino.inventario.riporto') }}">Riporta un inventario già esistente</a><a href="{{ route('magazzino.inventario.impostazioni') }}">Impostazioni dell'inventario</a>@endcan</p>
</x-layout>
