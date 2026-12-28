<x-layout titolo="Genitori e tutori">
    <x-slot:azioni><x-esporta rotta="genitori.esporta" /></x-slot:azioni>
    <x-senza-codice />
    <form class="row align-items-end"><x-campo nome="q" etichetta="Cognome, nome o codice fiscale" :valore="request('q')" col="col-md-5" /><div class="col-md-3 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    <x-tabella :colonne="['Nominativo', 'Studenti', 'Recapiti', 'Utenza', '']" vuoto="Nessun genitore trovato.">
        @foreach ($genitori as $g)
            <tr><td>{{ $g->nominativo }}<br><small class="text-secondary cf">{{ $g->codice_fiscale }}</small></td>
                <td>@foreach ($g->alunni as $a)<a href="{{ route('alunni.show', $a) }}">{{ $a->nominativo }}</a> {{ $a->classe?->nome }}<br>@endforeach</td>
                <td>{{ $g->email ?: 'Nessuna email' }}<br>{{ $g->cellulare }} {{ $g->telefono }}</td>
                <td>@if ($g->user)<code>{{ $g->user->username }}</code> <x-azione :url="route('utenti.reimposta', $g->user)" :conferma="\App\Services\Credenziali::conferma($g->user)" classe="btn btn-link btn-xs">Nuova password</x-azione>@else<x-azione :url="route('utenti.crea', ['genitore', $g->id])">Crea utenza</x-azione>@endif</td><td class="text-end"><x-anagrafica :persona="$g" /></td></tr>
        @endforeach
    </x-tabella>
    {{ $genitori->links('pagine') }}
</x-layout>
