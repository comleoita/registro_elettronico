<x-layout titolo="Studenti">
    <x-slot:azioni>
        <x-esporta rotta="alunni.esporta" />
        <a class="btn btn-outline-primary btn-sm" href="{{ route('importazione.form', 'alunni') }}">Importa</a>
        <a class="btn btn-primary btn-sm" href="{{ route('alunni.create') }}">Nuovo studente</a>
    </x-slot:azioni>
    <x-senza-codice />
    <form class="row align-items-end">
        <x-campo nome="q" etichetta="Cognome, nome o codice fiscale" :valore="request('q')" col="col-md-4" />
        <x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->mapWithKeys(fn ($c) => [$c->id => $c->nome_completo])" :valore="request('classe')" vuoto="Tutte" col="col-md-3" data-invia />
        <x-scelta nome="religione" etichetta="Ora di religione" :opzioni="config('registro.religione')" :valore="request('religione')" vuoto="Tutte le scelte" col="col-md-3" data-invia />
        <div class="col-md-2 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div>
    </form>
    <x-tabella :colonne="['Studente', 'Classe', 'Data di nascita', 'Codice fiscale', 'Email', '']" vuoto="Nessuno studente trovato.">
        @foreach ($alunni as $a)
            <tr><td><a href="{{ route('alunni.show', $a) }}">{{ $a->nominativo }}</a></td><td>{{ $a->classe?->nome ?? '-' }} {{ $a->gruppo?->nome }}</td><td>@giorno($a->data_nascita)</td><td class="cf">{{ $a->codice_fiscale }}</td><td>{{ $a->email }}</td><td class="text-end"><x-anagrafica :persona="$a" /></td></tr>
        @endforeach
    </x-tabella>
    {{ $alunni->links('pagine') }}
</x-layout>
