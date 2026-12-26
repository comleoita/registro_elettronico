<x-layout titolo="Tipi di modulo" :percorso="['Richieste' => route('moduli.richieste.index')]">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('moduli.tipi.create') }}">Nuovo modulo</a></x-slot:azioni>
    <p>I moduli forniti con il registro si possono adattare o disattivare. Uscite, entrate e deroghe accolte compaiono nel registro di classe; ferie, permessi, gite e scambi dei docenti in Sostituzioni.</p>
    <x-scheda><x-tabella :colonne="['Modulo', 'Chi lo invia', 'Chi lo gestisce', 'Richieste', 'Stato', '']">
        @foreach ($moduli as $m)<tr><td><a href="{{ route('moduli.tipi.edit', $m) }}">{{ $m->nome }}</a>@if ($m->codice) <span class="stato">Fornito</span>@endif @unless ($m->pratica)<br><small class="text-secondary">Senza pratica da gestire</small>@endunless</td>
            <td>{{ collect($m->invia)->map(fn ($k) => \App\Models\Modulo::INVIA[$k])->join(', ') }}</td><td>{{ collect($m->gestisce)->map(fn ($k) => \App\Models\Modulo::GESTISCE[$k])->join(', ') }}</td><td>{{ $m->richieste_count }}</td><td>{{ $m->attivo ? 'Attivo' : 'Non attivo' }}</td>
            <td>@if (! $m->codice && ! $m->richieste_count)<x-azione :url="route('moduli.tipi.destroy', $m)" metodo="delete" conferma="Eliminare il modulo?" classe="btn btn-link btn-xs">Elimina</x-azione>@endif</td></tr>@endforeach
    </x-tabella></x-scheda>
</x-layout>
