@use('App\Models\Magazzino\RichiestaMateriale')
<x-layout titolo="Richieste di materiale" :percorso="['Magazzino' => route('magazzino.index')]">
    <form class="row align-items-end"><x-campo nome="q" etichetta="Persona, classe o aula" :valore="request('q')" col="col-md-5" /><x-scelta nome="stato" etichetta="Stato" :opzioni="RichiestaMateriale::STATI" :valore="request('stato')" vuoto="Tutte" col="col-md-4" data-invia /><div class="col-md-3 mb-4"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    <x-tabella :colonne="['Chi', 'Materiale', 'Per', 'Stato']" vuoto="Nessuna richiesta.">
        @foreach ($richieste as $r)<tr><td><a href="{{ route('magazzino.richieste.show', $r) }}">{{ $r->richiedente }}</a><br><small class="text-secondary">{{ $r->created_at->format('d/m/Y') }}</small></td><td>{{ $r->righe->take(3)->map(fn ($x) => $x->articolo->nome)->join(', ') }}{{ $r->righe->count() > 3 ? ' e altro' : '' }}</td><td>{{ $r->destinazione }}</td><td>@include('magazzino.stato')</td></tr>@endforeach
    </x-tabella>{{ $richieste->links('pagine') }}
</x-layout>
