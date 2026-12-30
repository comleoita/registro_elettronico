<x-layout titolo="Codici fiscali mancanti">
    <p>Il codice fiscale è obbligatorio per tutti: senza un codice valido non si può usare il registro. Al primo accesso ognuno può indicare il proprio; se non torna con nome e data di nascita deve scriverlo la segreteria. Serve per creare le utenze e per entrare con SPID, CIE o CNS. Apri una persona per scriverlo, oppure importa di nuovo studenti e docenti da un file con la colonna del codice fiscale: chi ha già la scheda viene completato, senza doppioni.</p>
    <ul class="nav nav-tabs mb-4">@foreach (\App\Services\SchedePersone::TIPI as $k => [, $nome])<li class="nav-item"><a @class(['nav-link', 'active' => $k === $tipo]) @if ($k === $tipo) aria-current="page" @endif href="{{ route('anagrafica.mancanti', ['tipo' => $k]) }}">{{ $nome }} ({{ $conti[$k] }})</a></li>@endforeach</ul>
    <x-tabella :colonne="['Nominativo', 'Email', '']" vuoto="Hanno tutti il codice fiscale.">
        @foreach ($persone as $x)<tr><td>{{ $x->nominativo }}</td><td>{{ $x->email }}</td><td class="text-end"><x-anagrafica :persona="$x" /></td></tr>@endforeach
    </x-tabella>
    {{ $persone->links('pagine') }}
</x-layout>
