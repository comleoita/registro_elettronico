@php($confermata = $u->email && $u->email_verificata_il)
<x-layout titolo="Il tuo profilo">
    <x-scheda titolo="I tuoi dati">
        <dl class="dati-profilo">
            <div><dt>Nominativo</dt><dd>{{ $u->nominativo }}</dd></div>
            <div><dt>Nome utente</dt><dd>{{ $u->username }}</dd></div>
            <div><dt>Ruolo</dt><dd>{{ $u->ruolo->etichetta() }}</dd></div>
            <div><dt>Ultimo accesso</dt><dd>{{ $u->ultimo_accesso?->format('d/m/Y H:i') ?? '-' }}</dd></div>
        </dl>
        <p class="small text-secondary mt-3 mb-0">Se qualcosa non è corretto, rivolgiti alla segreteria.</p>
    </x-scheda>

    @if ($incarichi->isNotEmpty())<x-scheda titolo="I tuoi incarichi"><ul class="mb-0">@foreach ($incarichi as $i)<li>{{ $i->nome }}{{ $i->classe ? ', '.$i->classe->nome : '' }}, dal @giorno($i->dal){{ $i->al ? ' al '.$i->al->format('d/m/Y') : '' }}@if ($i->nomina_id && modulo('elezioni')) - <a href="{{ route('elezioni.nomine.decreto', $i->nomina_id) }}">Decreto di nomina</a>@elseif ($i->decreto && $i->inviato_il) - <a href="{{ route('incarichi.decreto', $i) }}">Decreto di nomina</a>@endif</li>@endforeach</ul></x-scheda>@endif

    <x-scheda titolo="Email" id="email">
        <p>@if ($confermata)Il tuo indirizzo <strong>{{ $u->email }}</strong> è confermato: puoi usarlo per gli avvisi e se dimentichi la password.
            @elseif ($u->email)L'indirizzo <strong>{{ $u->email }}</strong> non è ancora confermato. Finché non lo confermi non riceverai avvisi e non potrai recuperare la password da solo.
            @else Non hai indicato un indirizzo. Senza, per una nuova password dovrai andare in segreteria.@endif</p>
        @if ($inAttesa)<p>Abbiamo scritto a <strong>{{ $inAttesa }}</strong>: apri il collegamento nel messaggio per confermare.</p>@endif
        @if ($posta)
            <form method="post" action="{{ route('profilo.email') }}">@csrf
                <div class="row">
                    <x-campo nome="email" etichetta="Indirizzo email" tipo="email" :valore="$inAttesa ?? $u->email" required autocomplete="email" />
                    <x-campo nome="password_email" etichetta="La tua password" tipo="password" autocomplete="current-password" aiuto="Serve solo per cambiare indirizzo." />
                </div>
                <button class="btn btn-primary btn-sm">{{ $confermata ? 'Cambia indirizzo' : 'Invia il messaggio di conferma' }}</button>
            </form>
        @else<p class="mb-0">La scuola non ha ancora attivato l'invio delle email.</p>@endif
    </x-scheda>

    <x-scheda titolo="Avvisi" id="avvisi">
        <p>Tutti gli avvisi compaiono nel registro. Qui scegli quali ricevere anche altrove: i messaggi contengono solo l'avviso e il collegamento, mai voti o dati riservati.</p>
        @if (! $posta && ! $telegram && ! isset($canali['sms']))<p class="mb-0">La scuola non ha ancora attivato email e Telegram.</p>@else
            <form method="post" action="{{ route('profilo.notifiche') }}">@csrf @method('put')
                <div class="table-responsive"><table class="table align-middle scelta-avvisi">
                    <thead><tr><th scope="col">Avviso</th>@foreach ($canali as $canale)<th scope="col">{{ $canale }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($eventi as $k => $nome)<tr><td>{{ $nome }}</td>
                        @foreach ($canali as $c => $canale)<td>@if ($c === 'sms' && ! in_array($k, \App\Services\Sms::eventi(), true))<span class="text-secondary" aria-label="Non previsto">-</span>@else<input type="checkbox" name="{{ $c }}[]" value="{{ $k }}" aria-label="{{ $nome }}: {{ $canale }}" @checked(in_array($k, $preferenze->$c ?? [], true))>@endif</td>@endforeach</tr>@endforeach</tbody>
                </table></div>
                @if ($posta && ! $confermata)<p class="small">Per ricevere le email conferma prima il tuo indirizzo.</p>@endif
                @if (isset($canali['sms']))<p class="small">{{ ($numero = \App\Services\Sms::numero($u)) ? 'Gli SMS arrivano al numero che finisce con '.substr($numero, -3).'.' : 'Per ricevere gli SMS serve un numero di cellulare nella tua scheda: chiedi alla segreteria.' }}</p>@endif
                <button class="btn btn-primary btn-sm">Salva la scelta</button>
            </form>
        @endif
        @if ($telegram)
            <h3 class="h6 mt-4">Telegram</h3>
            @if ($preferenze->telegram_chat)
                <p>Il tuo Telegram è collegato. <x-azione :url="route('profilo.telegram.scollega')" metodo="delete" classe="btn btn-outline-primary btn-xs">Scollega</x-azione></p>
            @elseif (session('telegram'))
                <p>Apri il collegamento dal telefono o dal computer su cui usi Telegram e premi <strong>Avvia</strong>. Vale 15 minuti.</p>
                <p><a class="btn btn-primary btn-sm" href="https://t.me/{{ impostazione('telegram_bot') }}?start={{ session('telegram') }}" target="_blank" rel="noopener noreferrer">Apri Telegram</a></p>
                <p class="small mb-0">In alternativa scrivi a <strong>{{ '@'.impostazione('telegram_bot') }}</strong> il messaggio <code class="chiave">/start {{ session('telegram') }}</code></p>
            @else
                <x-azione :url="route('profilo.telegram')" classe="btn btn-outline-primary btn-sm">Collega Telegram</x-azione>
            @endif
        @endif
    </x-scheda>

    <x-scheda titolo="Password" id="password">
        <form method="post" action="{{ route('password.aggiorna') }}">@csrf @method('put')
            <input type="text" name="username" value="{{ $u->username }}" autocomplete="username" hidden>
            <div class="row">
                <x-campo nome="attuale" etichetta="Password attuale" tipo="password" col="col-md-4" required autocomplete="current-password" />
                <x-campo nome="password" etichetta="Nuova password" tipo="password" col="col-md-4" required autocomplete="new-password" aiuto="Almeno 10 caratteri, con maiuscole, minuscole e numeri." />
                <x-campo nome="password_confirmation" etichetta="Ripeti la nuova password" tipo="password" col="col-md-4" required autocomplete="new-password" />
            </div>
            <button class="btn btn-primary btn-sm">Cambia password</button>
        </form>
    </x-scheda>

    <x-scheda titolo="Codice temporaneo" id="codice">
        @if ($chiave)
            <p>Attivo dal @giorno($chiave->attivo_il). A ogni accesso si chiede anche il codice dell'app. Codici di recupero rimasti: <strong>{{ count($chiave->recupero ?? []) }}</strong>.@if ($obbligatorio) Per il tuo ruolo è obbligatorio: se lo disattivi dovrai configurarlo di nuovo.@endif</p>
            <form method="post" action="{{ route('profilo.codice.rigenera') }}" id="codice-temporaneo">@csrf
                <div class="row"><x-campo nome="password_codice" etichetta="La tua password" tipo="password" required autocomplete="current-password" /></div>
                <button class="btn btn-outline-primary btn-sm">Crea nuovi codici di recupero</button>
                <button class="btn btn-outline-danger btn-sm" name="_method" value="DELETE" formaction="{{ route('profilo.codice.disattiva') }}">Disattiva</button>
            </form>
        @else
            <p>Protegge il tuo accesso anche se qualcuno scopre la password: oltre alla password si chiede un codice generato da un'app sul telefono.</p>
            <a class="btn btn-primary btn-sm" href="{{ route('profilo.codice') }}">Attiva il codice temporaneo</a>
        @endif
    </x-scheda>

    @if ($google)
        <x-scheda titolo="Account Google"><p class="mb-0">Il tuo account Google della scuola è collegato dal {{ $google->created_at->format('d/m/Y') }}. <x-azione :url="route('profilo.google.scollega')" metodo="delete" conferma="Scollegare l'account Google?">Scollega</x-azione></p></x-scheda>
    @endif

    @if ($dispositivi->isNotEmpty())
        <x-scheda titolo="App collegate" id="app">
            <p>Questi dispositivi usano il registro con la tua utenza. Se ne hai perso uno, scollegalo e cambia la password.</p>
            <x-tabella :colonne="['Dispositivo', 'App', 'Ultimo uso', '']">@foreach ($dispositivi as $d)<tr><td>{{ $d->nome }}<br><small class="text-secondary">Collegato il @giorno($d->created_at)</small></td><td>{{ $d->applicazione->nome }}</td><td>{{ $d->ultimo_uso?->format('d/m/Y H:i') }}</td><td><x-azione :url="route('profilo.app.scollega', $d)" metodo="delete" conferma="Scollegare questo dispositivo?">Scollega</x-azione></td></tr>@endforeach</x-tabella>
        </x-scheda>
    @endif

    <x-scheda titolo="Sessioni aperte" id="sessioni">
        @if ($sessioni->isEmpty())<p class="mb-0">L'elenco non è disponibile su questo server. Cambiando la password si chiudono comunque tutte le altre sessioni.</p>@else
            <x-tabella :colonne="['Dispositivo', 'Indirizzo IP', 'Ultima attività', '']">@foreach ($sessioni as $s)<tr><td>{{ $s->dispositivo }}</td><td>{{ $s->ip }}</td><td>{{ $s->attiva_il->format('d/m/Y H:i') }}</td><td>@if ($s->questa)<strong>Questa sessione</strong>@else<x-azione :url="route('profilo.sessione.chiudi', $s->id)" metodo="delete">Chiudi</x-azione> @endif</td></tr>@endforeach</x-tabella>
            @if ($sessioni->count() > 1)<x-azione :url="route('profilo.sessioni.chiudi')" metodo="delete" classe="btn btn-primary btn-sm">Chiudi tutte le altre</x-azione> @endif
        @endif
    </x-scheda>
</x-layout>
