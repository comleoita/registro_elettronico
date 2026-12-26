<x-layout titolo="Albo e trasparenza" :percorso="['Protocollo' => route('protocollo.index')]">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('sito.albo') }}">Albo online</a><a class="btn btn-outline-primary btn-sm" href="{{ route('sito.trasparenza') }}">Amministrazione trasparente</a></x-slot:azioni>
    @include('protocollo.nav')
    @if (! $attivo)<div class="alert alert-warning">Il sito della scuola è spento: finché non lo accende il dirigente, queste pubblicazioni non sono visibili al pubblico.</div>@endif
    <p>Per pubblicare un atto apri la sua registrazione nel <a href="{{ route('protocollo.registro') }}">registro di protocollo</a> e premi "Pubblica".</p>
    <form class="filtri row"><x-campo nome="q" etichetta="Oggetto, tipologia o numero" :valore="$q" /><x-scelta nome="dove" etichetta="Dove" :opzioni="\App\Models\Protocollo\Pubblicazione::DOVE" :valore="$dove" vuoto="Ovunque" col="col-md-4" /><div class="col-md-2"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    <x-tabella :colonne="['N. albo', 'Titolo', 'Protocollo', 'Dove', 'Periodo', 'Stato']" vuoto="Nessuna pubblicazione.">
        @foreach ($pubblicazioni as $p)<tr><td>{{ $p->numero_albo ?? '-' }}</td><td>{{ $p->titolo }}</td><td><a href="{{ route('protocollo.show', $p->registrazione) }}">{{ $p->registrazione->numero_completo }}</a></td><td>{{ \App\Models\Protocollo\Pubblicazione::DOVE[$p->dove] }}<br><small class="text-secondary">{{ $p->voce }}</small></td><td>{{ $p->dal->format('d/m/Y') }} - {{ $p->al->format('d/m/Y') }}</td><td>{{ $p->stato }}</td></tr>@endforeach
    </x-tabella>{{ $pubblicazioni->links('pagine') }}
</x-layout>
