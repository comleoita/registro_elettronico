<x-layout titolo="Protocollo">
    <x-slot:azioni><x-esporta rotta="protocollo.esporta" /><a class="btn btn-primary btn-sm" href="{{ route('protocollo.nuovo') }}">Protocolla</a></x-slot:azioni>
    @include('protocollo.nav')
    <form class="mb-3">
        <div class="cerca-protocollo"><label class="visually-hidden" for="cerca-registro">Cerca nel protocollo</label><input type="search" class="form-control" id="cerca-registro" name="q" value="{{ request('q') }}" placeholder="Numero, oggetto, mittente o destinatario"><label class="visually-hidden" for="verso-registro">Tipo</label>
            <select class="form-select" name="verso" id="verso-registro"><option value="">Tutti</option>@foreach (config('protocollo.versi') as $k => $n)<option value="{{ $k }}" @selected(request('verso') === $k)>{{ $n }}</option>@endforeach</select><button class="btn btn-primary btn-sm">Cerca</button></div>
        <details class="mt-2" @if ($filtri) open @endif><summary>Altri filtri</summary><div class="row pt-4">
            <x-scelta nome="anno" etichetta="Anno" :opzioni="$anni" :valore="request('anno')" vuoto="Tutti" col="col-6 col-md-2" /><x-campo nome="dal" etichetta="Dal" tipo="date" :valore="request('dal')" col="col-6 col-md-2" /><x-campo nome="al" etichetta="Al" tipo="date" :valore="request('al')" col="col-6 col-md-2" />
            <x-scelta nome="stato" etichetta="Solo" :opzioni="['annullate' => 'Annullate', 'riservate' => 'Riservate', 'senza_fascicolo' => 'Senza fascicolo', 'senza_voce' => 'Senza titolario']" :valore="request('stato')" vuoto="Tutte" col="col-6 col-md-3" />
            <x-scelta nome="tipo" etichetta="Documento del registro" :opzioni="array_map(fn ($t) => $t['nome'], config('protocollo.tipi'))" :valore="request('tipo')" vuoto="Tutti" /><x-scelta nome="voce" etichetta="Titolario" :opzioni="$voci" :valore="request('voce')" vuoto="Tutto" />
        </div><a href="{{ route('protocollo.registro') }}">Togli i filtri</a></details>
    </form>
    <div class="registro-protocollo"><x-tabella :colonne="['Numero', 'Tipo', 'Da / a', 'Oggetto', 'File']" vuoto="Nessuna registrazione.">
        @foreach ($righe as $r)
            @php($vede = $r->vede(auth()->user()))
            <tr @class(['annullata' => $r->annullata_il])><td class="text-nowrap">@if ($vede)<a href="{{ route('protocollo.show', $r) }}"><strong>{{ $r->progressivo }}</strong></a>@else<strong>{{ $r->progressivo }}</strong>@endif<br><small class="text-secondary">{{ $r->registrata_il->format('d/m/Y H:i') }}</small></td>
                <td><span class="stato verso-{{ $r->verso }}">{{ config('protocollo.versi')[$r->verso] }}</span></td><td>{{ $vede ? $r->controparte : 'Riservato' }}@if ($vede && $r->fiscali)<small class="fiscale">{{ $r->fiscali }}</small>@endif</td>
                <td>{{ $vede ? $r->oggetto : 'Riservato' }}@if ($r->annullata_il) <span class="badge bg-danger">Annullato</span>@endif @if ($vede && $r->eRiservata())<span class="badge bg-secondary">Riservato</span>@endif<br><small class="text-secondary">{{ $r->voce?->etichetta }}</small></td><td>{{ $r->documenti_count ?: '-' }}</td></tr>
        @endforeach
    </x-tabella></div>{{ $righe->links() }}
</x-layout>
