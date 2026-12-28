<x-layout titolo="Genitori e tutori">
    <x-slot:azioni><x-esporta rotta="genitori.esporta" /></x-slot:azioni>
    <form class="row align-items-end"><x-campo nome="q" etichetta="Cognome, nome o codice fiscale" :valore="request('q')" col="col-md-5" /><div class="col-md-3 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    <x-tabella :colonne="['Nominativo', 'Studenti', 'Recapiti', 'Utenza']" vuoto="Nessun genitore trovato.">
        @foreach ($genitori as $g)
            <tr><td>{{ $g->nominativo }}<br><small class="text-secondary">{{ $g->codice_fiscale }}</small></td>
                <td>@foreach ($g->alunni as $a)<a href="{{ route('alunni.show', $a) }}">{{ $a->nominativo }}</a> {{ $a->classe?->nome }}<br>@endforeach</td>
                <td><details><summary>{{ $g->email ?: 'Nessuna email' }} {{ $g->telefono }}</summary><form method="post" action="{{ route('genitori.update', $g) }}" class="pt-4">@csrf @method('put')<div class="row">
                    @foreach (['cognome' => 'Cognome', 'nome' => 'Nome', 'email' => 'Email', 'telefono' => 'Telefono'] as $c => $n)<div class="col-md-6 mb-2"><label class="small">{{ $n }}<input class="form-control" name="{{ $c }}" value="{{ $g->$c }}"></label></div>@endforeach
                </div><button class="btn btn-primary btn-xs">Salva</button></form></details></td>
                <td>@if ($g->user)<code>{{ $g->user->username }}</code> <x-azione :url="route('utenti.reimposta', $g->user)" :conferma="\App\Services\Credenziali::conferma($g->user)" classe="btn btn-link btn-xs">Nuova password</x-azione>@else<x-azione :url="route('utenti.crea', ['genitore', $g->id])">Crea utenza</x-azione>@endif</td></tr>
        @endforeach
    </x-tabella>
    {{ $genitori->links('pagine') }}
</x-layout>
