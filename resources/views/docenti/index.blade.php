<x-layout titolo="Docenti">
    <x-slot:azioni>
        <x-esporta rotta="docenti.esporta" />
        <a class="btn btn-outline-primary btn-sm" href="{{ route('importazione.form', 'docenti') }}">Importa</a>
        <a class="btn btn-primary btn-sm" href="{{ route('docenti.create') }}">Nuovo docente</a>
    </x-slot:azioni>
    <x-senza-codice />
    <form class="row align-items-end">
        <x-campo nome="q" etichetta="Cognome, nome o codice fiscale" :valore="request('q')" col="col-md-4" />
        <x-scelta nome="contratto" etichetta="Contratto" :opzioni="['indeterminato' => 'Tempo indeterminato', 'determinato' => 'Tempo determinato']" :valore="request('contratto')" vuoto="Tutti" col="col-md-3" data-invia />
        @if (count($plessi = \App\Models\Plesso::scelte()) > 1)<x-scelta nome="plesso" etichetta="Plesso" :opzioni="$plessi" :valore="request('plesso')" vuoto="Tutti" col="col-md-3" data-invia />@endif
        <div class="col-md-2 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div>
    </form>
    <x-tabella :colonne="['Docente', 'Classe di concorso', 'Contratto', 'Stato', 'Email', '']" vuoto="Nessun docente trovato.">
        @foreach ($docenti as $d)
            <tr><td><a href="{{ route('docenti.show', $d) }}">{{ $d->nominativo }}</a></td><td title="{{ $d->classeConcorso?->denominazione }}">{{ $d->classeConcorso?->codice ?? '-' }}</td>
                <td>{{ $d->tempo_determinato ? 'Tempo determinato' : 'Tempo indeterminato' }}@if ($d->tempo_determinato && $c = $d->contratti->sortByDesc('al')->first()) <small class="text-secondary">fino al @giorno($c->al)</small>@endif</td>
                <td>{{ $d->inServizio() ? 'In servizio' : 'Non in servizio' }}</td><td>{{ $d->email }}</td><td class="text-end"><x-anagrafica :persona="$d" /></td></tr>
        @endforeach
    </x-tabella>
    {{ $docenti->links('pagine') }}
</x-layout>
