@use('App\Models\Magazzino\Bene')
@use('App\Services\Magazzino')
@use('App\Services\Inventario')
@use('App\Models\Inventario\Variazione')
<x-layout :titolo="$r->nome" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index')]">
    <x-slot:azioni><x-esporta rotta="magazzino.inventario.registro.esporta" :parametri="['registro' => $r->id]" /></x-slot:azioni>
    @if ($r->chiuso_il)<div class="alert alert-info">Registro chiuso il @giorno($r->chiuso_il) con il rinnovo: i beni ancora in uso sono passati nel nuovo registro.</div>@endif
    @if ($r->concedente)<x-scheda titolo="Beni di un altro ente"><dl class="row mb-0"><dt class="col-sm-3">Concedente</dt><dd class="col-sm-9">{{ $r->concedente }}</dd><dt class="col-sm-3">Titolo</dt><dd class="col-sm-9">{{ $r->titolo_concessione }}</dd><dt class="col-sm-3">Disposizioni</dt><dd class="col-sm-9 testo-libero">{{ $r->disposizioni ?: 'Nessuna indicata' }}</dd></dl></x-scheda>@endif
    @if ($incompleti->isNotEmpty())<div class="alert alert-warning">{{ $incompleti->count() === 1 ? 'A un bene mancano' : 'A '.$incompleti->count().' beni mancano' }} dati che questo inventario richiede. Aprilo e usa "Correggi":
        @foreach ($incompleti->take(10) as $b)<a href="{{ route('magazzino.beni.show', $b) }}">n. {{ $b->numero_inventario }}</a>{{ $loop->last ? '' : ', ' }}@endforeach{{ $incompleti->count() > 10 ? ' e altri' : '' }}.</div>@endif
    <form class="row align-items-end"><x-campo nome="q" etichetta="Numero d'inventario o nome" :valore="request('q')" col="col-md-4" /><x-scelta nome="mostra" etichetta="Mostra" :opzioni="['uso' => 'In inventario', 'scaricati' => 'Scaricati', 'tutti' => 'Tutti']" :valore="request('mostra', 'uso')" col="col-md-2" data-invia /><x-scelta nome="stato" etichetta="Stato" :opzioni="Bene::STATI" :valore="request('stato')" vuoto="Tutti" col="col-md-2" data-invia /><x-scelta nome="provenienza" etichetta="Provenienza" :opzioni="array_map(fn ($p) => $p[0], Inventario::PROVENIENZE)" :valore="request('provenienza')" vuoto="Tutte" col="col-md-2" data-invia /><div class="col-md-2 mb-4"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    <x-tabella :colonne="['N.', 'Descrizione', 'Dove', 'Stato', 'Provenienza', 'Valore']" vuoto="Nessun bene.">
        @foreach ($beni as $b)<tr><td>{{ $b->numero_inventario }}</td><td><a href="{{ route('magazzino.beni.show', $b) }}">{{ $b->nome }}</a>@if ($b->quantita > 1) (n. {{ $b->quantita }})@endif</td><td>{{ $b->dove }}</td><td>{{ $b->dismesso_il ? 'Scaricato' : Bene::STATI[$b->stato] }}</td><td>{{ Inventario::PROVENIENZE[$b->provenienza][0] ?? '' }}</td><td class="text-nowrap">{{ Magazzino::euro($b->valore) }}</td></tr>@endforeach
    </x-tabella>{{ $beni->links('pagine') }}
    <x-scheda titolo="Giornale delle scritture">
        <x-slot:azioni><x-esporta rotta="magazzino.inventario.registro.giornale" :parametri="['registro' => $r->id]" /></x-slot:azioni>
        <p class="small text-secondary">Le ultime 20 scritture. Per averle tutte, in ordine di data, usa "Esporta".</p>
        <x-tabella :colonne="['Data', 'N.', 'Scrittura', 'Causale', 'Variazione']" vuoto="Nessuna scrittura.">
            @foreach ($scritture as $v)<tr><td>@giorno($v->data)</td><td>{{ $v->numero }}</td><td>{{ Variazione::TIPI[$v->tipo] }}<br><small class="text-secondary">{{ $v->descrizione }}</small></td><td>{{ $v->causale }}</td><td class="text-nowrap">{{ Magazzino::euro($v->variazione) }}</td></tr>@endforeach
        </x-tabella>
    </x-scheda>
</x-layout>
