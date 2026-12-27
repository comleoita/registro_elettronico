@php($dirigente = auth()->user()->dirigente())
<x-layout titolo="API">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('impostazioni.api.funzioni') }}">Funzioni disponibili</a>
        @if ($dirigente)<button class="btn btn-primary btn-sm" type="button" data-modale="#nuova-app">Aggiungi un'app</button> @endif</x-slot:azioni>
    <p>Le API permettono a un'app per telefono di usare il registro. Ognuno vede e fa solo ciò che vede e può fare nelle pagine web, e accede dalla pagina del registro con la sua password, il codice temporaneo, SPID, CIE o Google.</p>
    @unless ($utilizzabile)<div class="alert alert-warning">Per accenderle il registro deve avere un indirizzo pubblico https://. Ora è {{ $emittente }}.</div>@endunless

    <x-scheda titolo="Stato">
        <p><span class="badge {{ $attive ? 'bg-success' : 'bg-secondary' }}">{{ $attive ? 'Accese' : 'Spente' }}</span> {{ $attive ? 'Le app dell\'elenco qui sotto possono collegarsi.' : 'Nessuna app può collegarsi.' }}</p>
        @if ($dirigente)<x-azione :url="route('impostazioni.api.attiva')" metodo="put" :dati="['attive' => $attive ? 0 : 1]" :conferma="$attive ? 'Spegnere le API? Le app smettono subito di funzionare.' : null" :classe="$attive ? 'btn btn-outline-danger btn-sm' : 'btn btn-primary btn-sm'">{{ $attive ? 'Spegni' : 'Accendi' }}</x-azione>
        @else<p class="mb-0 small text-secondary">Le accende e le spegne il dirigente.</p>@endif
    </x-scheda>

    <x-scheda titolo="App riconosciute">
        <x-tabella :colonne="['App', 'Client ID', 'Chi può usarla', 'Dispositivi', '']" vuoto="Nessuna app: aggiungi quella che la scuola vuole usare.">
            @foreach ($applicazioni as $a)<tr><td>{{ $a->nome }}<br><span class="badge {{ $a->attiva ? 'bg-success' : 'bg-secondary' }}">{{ $a->attiva ? 'Attiva' : 'Spenta' }}</span></td><td><code class="chiave">{{ $a->client_id }}</code></td>
                <td>{{ count($a->ruoli) === $ruoli->count() ? 'Tutti' : collect($a->ruoli)->map(fn ($r) => $ruoli[$r] ?? $r)->implode(', ') }}</td><td>{{ $collegati[$a->id] ?? 0 }}</td>
                <td>@if ($dirigente)<button class="btn btn-outline-primary btn-xs" type="button" data-modale="#modifica-app" data-dati="{{ json_encode(['azione' => route('impostazioni.api.app.update', $a), 'campi' => ['nome' => $a->nome, 'ritorni' => implode("\n", $a->ritorni), 'attiva' => $a->attiva, 'ruoli[]' => $a->ruoli]]) }}">Modifica</button>
                    <x-azione :url="route('impostazioni.api.app.destroy', $a)" metodo="delete" conferma="Eliminare l'app? Tutti i dispositivi che la usano saranno scollegati." classe="btn btn-link btn-xs">Elimina</x-azione> @endif</td></tr>@endforeach
        </x-tabella>
    </x-scheda>

    <x-scheda titolo="Dispositivi collegati" id="dispositivi">
        <x-slot:azioni>@if ($collegati->sum() > 0)<x-azione :url="route('impostazioni.api.dispositivi.tutti')" metodo="delete" conferma="Scollegare tutti i dispositivi? Ognuno dovrà accedere di nuovo." classe="btn btn-outline-danger btn-sm">Scollega tutti</x-azione> @endif</x-slot:azioni>
        <form class="row align-items-end"><x-campo nome="q" etichetta="Cognome o nome utente" :valore="request('q')" col="col-md-5" /><div class="col-md-2 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
        <x-tabella :colonne="['Persona', 'Dispositivo', 'App', 'Ultimo uso', '']" vuoto="Nessun dispositivo.">
            @foreach ($dispositivi as $d)<tr><td>{{ $d->user->nominativo }}<br><small class="text-secondary">{{ $d->user->ruolo->etichetta() }}</small></td><td>{{ $d->nome }}</td><td>{{ $d->applicazione->nome }}</td><td>{{ $d->ultimo_uso?->format('d/m/Y H:i') }}</td>
                <td><x-azione :url="route('impostazioni.api.dispositivi.scollega', $d)" metodo="delete" conferma="Scollegare questo dispositivo?">Scollega</x-azione></td></tr>@endforeach
        </x-tabella>{{ $dispositivi->links('pagine') }}
    </x-scheda>

    <x-pannello titolo="Dati per chi sviluppa l'app">
        <p>L'app apre la pagina di accesso nel browser del telefono e usa il codice di autorizzazione con PKCE. La guida completa è nel file api.md del progetto.</p>
        <dl class="row mb-0">@foreach (['Indirizzo delle API' => '/'.\App\Http\Api\Contratto::PREFISSO, 'Descrizione OpenAPI' => route('api.descrizione', [], false), 'Accesso (authorization)' => route('sso.autorizza', [], false), 'Token' => route('sso.token', [], false), 'Revoca' => route('sso.revoca', [], false)] as $n => $r)<dt class="col-md-4">{{ $n }}</dt><dd class="col-md-8"><code class="chiave">{{ $emittente.$r }}</code></dd>@endforeach
            <dt class="col-md-4">Ambito (scope)</dt><dd class="col-md-8"><code>registro</code></dd></dl>
    </x-pannello>
    @if ($dirigente)
        <x-modale id="nuova-app" titolo="Aggiungi un'app" :azione="route('impostazioni.api.app.store')" salva="Aggiungi">@include('api.campi', ['nuova' => true])</x-modale>
        <x-modale id="modifica-app" titolo="Modifica l'app" azione="#" metodo="put">@include('api.campi', ['nuova' => false])</x-modale>
    @endif
</x-layout>
