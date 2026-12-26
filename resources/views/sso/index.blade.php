<x-layout titolo="Servizi collegati" :percorso="['Accessi e sicurezza' => route('impostazioni.accessi')]">
    <x-slot:azioni><button class="btn btn-primary btn-sm" type="button" data-modale="#nuovo-servizio">Collega un servizio</button></x-slot:azioni>
    <p>Con un solo account si entra anche in Google Workspace e nei siti della scuola: si apre la pagina di accesso del registro, con password, codice temporaneo, SPID o CIE.</p>
    @unless ($utilizzabile)<div class="alert alert-warning">Per usare questa funzione il registro deve avere un indirizzo pubblico https://. Ora è {{ $emittente }}.</div>@endunless
    @if ($nuovo = session('servizio'))
        @php $creato = $applicazioni->firstWhere('id', $nuovo[0]); @endphp
        @if ($creato)<div class="alert alert-success" role="status"><strong>{{ $creato->nome }}: copia ora il segreto, non sarà più mostrato.</strong><br>Client ID: <code class="chiave">{{ $creato->client_id }}</code><br>Client secret: <code class="chiave">{{ $nuovo[1] }}</code></div>@endif
    @endif

    @forelse ($applicazioni as $a)
        <x-scheda :titolo="$a->nome">
            <x-slot:azioni><button class="btn btn-outline-primary btn-xs" type="button" data-modale="#modifica-servizio" data-dati="{{ json_encode(['azione' => route('impostazioni.servizi.update', $a), 'campi' => ['nome' => $a->nome, 'ritorni' => implode("\n", $a->ritorni), 'attiva' => $a->attiva, 'ruoli[]' => $a->ruoli]]) }}">Modifica</button>
                <x-azione :url="route('impostazioni.servizi.segreto', $a)" conferma="Creare un nuovo segreto? Quello attuale smette subito di funzionare." classe="btn btn-link btn-xs">Nuovo segreto</x-azione>
                <x-azione :url="route('impostazioni.servizi.destroy', $a)" metodo="delete" conferma="Eliminare il collegamento? Nessuno potrà più entrare nel servizio con il registro." classe="btn btn-link btn-xs">Elimina</x-azione></x-slot:azioni>
            <p class="mb-2"><span class="badge {{ $a->attiva ? 'bg-success' : 'bg-secondary' }}">{{ $a->attiva ? 'Attivo' : 'Spento' }}</span> {{ collect($a->ruoli)->map(fn ($r) => $ruoli[$r] ?? $r)->implode(', ') }}</p>
            <p class="mb-0 small">Client ID: <code class="chiave">{{ $a->client_id }}</code></p>
        </x-scheda>
    @empty<x-scheda><p class="mb-0">Nessun servizio collegato.</p></x-scheda>@endforelse

    <x-pannello titolo="Google Workspace: come si collega">
        <ol><li>Collega qui un servizio di tipo Google Workspace e copia Client ID e segreto.</li>
            <li>Nella console di amministrazione Google apri Sicurezza, Autenticazione, SSO con IdP di terze parti e aggiungi un profilo OIDC. Come Issuer URL inserisci <code class="chiave">{{ $emittente }}</code>.</li>
            <li>Copia la Redirect URI mostrata da Google negli indirizzi di ritorno del servizio e attivalo.</li>
            <li>Associa gli account qui sotto, poi in Google assegna il profilo a un piccolo gruppo di prova prima di estenderlo a tutti.</li></ol>
        <p class="mb-0">I super amministratori di Google continuano a usare la password di Google: tienine almeno uno per rientrare se il registro non fosse raggiungibile.</p>
    </x-pannello>
    <x-pannello titolo="WordPress e altri siti: come si collegano">
        <ol><li>Nel sito installa un componente per l'accesso OpenID Connect e copia il suo indirizzo di ritorno.</li>
            <li>Collega qui un servizio di tipo Sito e riporta nel componente Client ID, segreto e gli indirizzi seguenti.</li></ol>
        <dl class="row mb-0">@foreach (['Configurazione automatica' => 'sso.configurazione', 'Accesso (authorization)' => 'sso.autorizza', 'Token' => 'sso.token', 'Dati utente (userinfo)' => 'sso.utente', 'Chiavi (JWKS)' => 'sso.chiavi', 'Uscita' => 'sso.esci'] as $n => $r)<dt class="col-md-4">{{ $n }}</dt><dd class="col-md-8"><code class="chiave">{{ $emittente.route($r, [], false) }}</code></dd>@endforeach
            <dt class="col-md-4">Ambiti (scope)</dt><dd class="col-md-8"><code>openid email profile</code></dd><dt class="col-md-4">Nome utente</dt><dd class="col-md-8"><code>preferred_username</code>; il ruolo è in <code>ruolo</code></dd></dl>
    </x-pannello>
    <x-scheda titolo="Account Google della scuola">
        <p>Ogni utenza va abbinata al suo account Google. Associati finora: {{ $associati }}. Qui completi quelli mancanti con nome utente e dominio; i singoli si correggono in <a href="{{ route('utenti.index') }}">Utenze e credenziali</a>.</p>
        <div class="alert alert-warning">Se gli account Google esistono già, controlla gli omonimi: un abbinamento sbagliato apre la posta di un'altra persona.</div>
        <form method="post" action="{{ route('impostazioni.servizi.account') }}">@csrf<div class="row"><x-campo nome="dominio" etichetta="Dominio Google" :valore="$dominio" required aiuto="Per esempio scuola.edu.it" />
            <div class="col-12"><div class="row">@foreach ($ruoli as $k => $n)@if ($k !== 'genitore')<x-spunta nome="ruoli_account[]" :val="$k" :etichetta="$n" :valore="in_array($k, old('ruoli_account', ['docente', 'studente']), true)" col="col-md-4" />@endif @endforeach</div></div></div>
            <button class="btn btn-primary btn-sm mt-3">Completa gli account mancanti</button></form>
    </x-scheda>
    <x-modale id="nuovo-servizio" titolo="Collega un servizio" :azione="route('impostazioni.servizi.store')" salva="Collega">@include('sso.campi', ['nuova' => true])</x-modale>
    <x-modale id="modifica-servizio" titolo="Modifica il servizio" azione="#" metodo="put">@include('sso.campi', ['nuova' => false])</x-modale>
</x-layout>
