@php($u = auth()->user())
<x-layout titolo="Circolari e comunicazioni">
    @if ($u->personale())<x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('circolari.create') }}">{{ $u->gestione() ? 'Nuova circolare' : 'Nuova comunicazione' }}</a></x-slot:azioni>
        <ul class="nav nav-tabs mb-4">@foreach (['ricevute' => 'Ricevute', 'gestite' => $u->gestione() ? 'Archivio e bozze' : 'Inviate da me'] as $k => $n)<li class="nav-item"><a @class(['nav-link', 'active' => $vista === $k]) href="{{ route('circolari.index', ['vista' => $k]) }}">{{ $n }}</a></li>@endforeach</ul>@endif
    <form class="row align-items-end"><input type="hidden" name="vista" value="{{ $vista }}"><x-campo nome="q" etichetta="Titolo o numero" :valore="request('q')" col="col-md-5" /><x-scelta nome="tipo" etichetta="Tipo" :opzioni="['circolare' => 'Circolari', 'comunicazione' => 'Comunicazioni']" :valore="request('tipo')" vuoto="Tutte" col="col-md-4" data-invia /><div class="col-md-3 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    <x-tabella :colonne="$vista === 'gestite' ? ['Numero', 'Titolo', 'Pubblicata il', 'Letture'] : ['Numero', 'Titolo', 'Pubblicata il', 'Stato']" vuoto="Nessuna circolare.">
        @foreach ($circolari as $c)
            @php($p = $vista === 'ricevute' ? $c->destinatari->first()?->pivot : null)
            <tr><td>{{ $c->protocollo }}</td><td><a href="{{ route('circolari.show', $c) }}" @class(['fw-bold' => $p && ! $p->letta_il])>{{ $c->titolo }}</a>@if ($c->categoria)<br><small class="text-secondary">{{ $c->categoria }}</small>@endif</td><td>@giorno($c->pubblicata_il)</td>
                <td>@if ($p){{ $p->confermata_il ? 'Confermata' : (($c->richiede_conferma || $c->richiede_adesione) ? 'Risposta richiesta' : ($p->letta_il ? 'Letta' : 'Da leggere')) }}@else{{ $c->pubblicata_il ? "{$c->lette_count} su {$c->destinatari_count}" : ($c->inFirma() ? 'In coda per la firma' : 'Bozza') }}@endif</td></tr>
        @endforeach
    </x-tabella>{{ $circolari->links('pagine') }}
</x-layout>
