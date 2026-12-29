@use('App\Models\Magazzino\RichiestaMateriale')
@use('App\Models\Magazzino\Bene')
<x-layout titolo="Materiale e beni">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('magazzino.richieste.nuova') }}">Chiedi materiale</a></x-slot:azioni>
    <x-scheda titolo="Le tue richieste"><x-tabella :colonne="['Richiesta', 'Per', 'Stato']" vuoto="Non hai ancora chiesto materiale.">
        @foreach ($richieste as $r)<tr><td><a href="{{ route('magazzino.richieste.show', $r) }}">{{ $r->righe->take(3)->map(fn ($x) => $x->articolo->nome)->join(', ') }}{{ $r->righe->count() > 3 ? ' e altro' : '' }}</a><br><small class="text-secondary">{{ $r->created_at->format('d/m/Y') }}</small></td><td>{{ $r->destinazione }}</td><td>@include('magazzino.stato')</td></tr>@endforeach
    </x-tabella>{{ $richieste->links('pagine') }}</x-scheda>
    <x-scheda titolo="Beni affidati a te"><x-tabella :colonne="['Bene', 'Dove', 'Dal', 'Verbale']" vuoto="Nessun bene.">
        @foreach ($beni as $r)<tr><td><a href="{{ route('magazzino.beni.show', $r->bene) }}">{{ $r->descrizione }}</a></td><td>{{ $r->bene->dove }}</td><td>@giorno($r->affidamento->dal)</td><td><a href="{{ route('magazzino.affidamenti.show', $r->affidamento) }}">Apri<span class="visually-hidden"> l'affidamento di {{ $r->descrizione }}</span></a></td></tr>@endforeach
    </x-tabella></x-scheda>
</x-layout>
