@use('App\Models\Magazzino\Bene')
<x-layout :titolo="$b->codice.' '.$b->nome" :percorso="['Magazzino' => route('magazzino.index'), 'Beni della scuola' => route('magazzino.beni.index')]">
    <x-slot:azioni>@if (! $b->aperto && ! $b->dismesso_il)<a class="btn btn-primary btn-sm" href="{{ route('magazzino.affidamenti.nuovo', ['beni' => [$b->id]]) }}">Affida</a>@endif <a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.etichette', ['beni' => [$b->id]]) }}">Etichetta</a> <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-bene">Modifica</button></x-slot:azioni>
    @if ($b->daInventario())<div class="alert alert-warning">Vale più di 200 euro: va iscritto nell'inventario (art. 31, comma 5, D.I. 129/2018). @can('tiene-inventario')<a href="{{ route('magazzino.inventario.iscrivi', ['bene' => $b->id]) }}">Iscrivi in inventario</a>@else Lo iscrive il DSGA.@endcan</div>@endif
    @if ($b->dismesso_il)<div class="alert alert-warning">Dismesso il @giorno($b->dismesso_il): {{ $b->dismesso_motivo }}</div>@endif
    <x-scheda titolo="Dati"><dl class="row mb-0">
        <dt class="col-sm-3">Affidato a</dt><dd class="col-sm-9">@if ($b->aperto)<a href="{{ route('magazzino.affidamenti.show', $b->aperto->affidamento_id) }}">{{ $b->aperto->affidamento->persona }}</a>, dal @giorno($b->aperto->affidamento->dal)@else Nessuno @endif</dd>
        <dt class="col-sm-3">Dove</dt><dd class="col-sm-9">{{ $b->dove ?: '-' }}</dd><dt class="col-sm-3">Stato</dt><dd class="col-sm-9">{{ Bene::STATI[$b->stato] }}</dd>
        <dt class="col-sm-3">Categoria</dt><dd class="col-sm-9">{{ $b->categoria ?? '-' }}</dd><dt class="col-sm-3">Matricola</dt><dd class="col-sm-9">{{ $b->seriale ?? '-' }}</dd>
        <dt class="col-sm-3">Valore</dt><dd class="col-sm-9">{{ \App\Services\Magazzino::euro($b->valore) ?: '-' }}</dd>
        @if ($b->acquistato_il || $b->fornitore)<dt class="col-sm-3">Acquisto</dt><dd class="col-sm-9">{{ implode(', ', array_filter([$b->acquistato_il?->format('d/m/Y'), $b->fornitore])) }}</dd>@endif
        @if ($b->note)<dt class="col-sm-3">Note</dt><dd class="col-sm-9 testo-libero">{{ $b->note }}</dd>@endif
    </dl></x-scheda>
    @if ($b->registro_id)
        @can('vede-inventario')@include('magazzino.inventario.bene')@else<p>Iscritto in inventario con il numero {{ $b->numero_inventario }}.</p>@endcan
    @endif
    <x-scheda titolo="Storico degli affidamenti"><x-tabella :colonne="['A chi', 'Dal', 'Restituito', 'Stato']" vuoto="Mai affidato.">
        @foreach ($storico as $r)<tr><td><a href="{{ route('magazzino.affidamenti.show', $r->affidamento_id) }}">{{ $r->affidamento->persona }}</a>@if ($r->affidamento->luogo)<br><small class="text-secondary">{{ $r->affidamento->luogo }}</small>@endif</td><td>@giorno($r->affidamento->dal)</td><td>@if ($r->restituito_il)@giorno($r->restituito_il)@else In corso @endif</td><td>{{ Bene::STATI[$r->stato_consegna] }}{{ $r->stato_restituzione ? ', poi '.mb_strtolower(Bene::STATI[$r->stato_restituzione]) : '' }}@if ($r->note_restituzione)<br><small class="text-secondary">{{ $r->note_restituzione }}</small>@endif</td></tr>@endforeach
    </x-tabella></x-scheda>
    @if ($b->registro_id)
    @elseif ($b->dismesso_il)<x-azione :url="route('magazzino.beni.riprendi', $b)" classe="btn btn-outline-primary btn-sm">Rimetti in uso</x-azione>
    @elseif (! $b->aperto)<button type="button" class="btn btn-outline-danger btn-sm" data-modale="#modale-dismetti">Dismetti</button>
        <x-modale id="modale-dismetti" titolo="Dismetti il bene" :azione="route('magazzino.beni.dismetti', $b)" salva="Dismetti"><p class="col-12">Il bene esce dagli elenchi, ma la scheda e il numero restano.</p><x-campo nome="motivo" etichetta="Motivo" maxlength="200" required col="col-12" aiuto="Per esempio rotto, perso, inserito per errore." /></x-modale>@endif
    <x-modale id="modale-bene" titolo="Modifica" :azione="route('magazzino.beni.update', $b)" metodo="put" larga>@include('magazzino.bene-campi')</x-modale>
</x-layout>
