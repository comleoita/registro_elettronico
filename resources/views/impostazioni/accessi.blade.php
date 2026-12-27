@use('App\Services\OpenId')
@use('App\Support\Segreti')
<x-layout titolo="Accessi e sicurezza">
    @if (! $stessoIndirizzo)<div class="alert alert-warning">L'indirizzo del registro impostato sul server (APP_URL) è <strong>{{ config('app.url') }}</strong>, diverso da quello che stai usando. Va corretto: gli accessi esterni e i collegamenti nelle email usano quello.</div>@endif

    <x-scheda titolo="Codice temporaneo"><form method="post" action="{{ route('impostazioni.accessi.codice') }}">@csrf @method('put')
        <p>Ogni utente può attivarlo dal profilo. Qui scegli per chi è obbligatorio: al prossimo accesso dovrà configurarlo prima di continuare.</p>
        <div class="row">@foreach ($ruoli as $k => $n)<x-spunta nome="ruoli[]" :val="$k" :etichetta="$n" :valore="in_array($k, $obbligatori, true)" col="col-md-4" />@endforeach</div>
        <hr>
        <div class="row"><x-spunta nome="non_con_spid" etichetta="Non chiederlo a chi entra con SPID, CIE, eIDAS o CNS" :valore="impostazione('due_fattori_non_con_spid', '1') === '1'" col="col-12" /></div>
        <p class="small text-secondary">Dopo l'accesso con password o con Google il codice si chiede sempre, se attivo.</p>
        <button class="btn btn-primary btn-sm">Salva</button>
    </form></x-scheda>

    @can('dirigente')<x-scheda titolo="Usare il registro per entrare altrove"><p>Con le credenziali del registro si può entrare anche in Google Workspace, in WordPress e in altri siti della scuola.</p><a class="btn btn-outline-primary btn-sm" href="{{ route('impostazioni.servizi.index') }}">Servizi collegati</a></x-scheda> @endcan

    <x-scheda titolo="Entrare con Google Workspace">
        <p>Entra solo chi ha un account dei domini indicati e la stessa email nella propria utenza. Non si creano mai nuove utenze.</p>
        <form method="post" action="{{ route('impostazioni.accessi.fornitore', 'google') }}" autocomplete="off">@csrf @method('put')<div class="row">
            <x-campo nome="google_client" etichetta="ID client" :valore="impostazione('google_client')" />
            <x-campo nome="google_segreto" etichetta="Client secret" tipo="password" autocomplete="new-password" :aiuto="Segreti::leggi('google_segreto') ? 'Già salvato: scrivi solo per sostituirlo.' : null" />
            <x-campo nome="google_domini" etichetta="Domini della scuola" :valore="impostazione('google_domini')" aiuto="Dominio principale di Google Workspace, per esempio scuola.edu.it. Più domini si separano con una virgola." />
            <div class="col-md-6"><p class="mb-1">Indirizzo di ritorno da indicare a Google:</p><code class="chiave">{{ OpenId::ritorno('google') }}</code></div>
            <x-spunta nome="google_attivo" etichetta="Mostra questo accesso nella pagina di ingresso" :valore="$google" col="col-12 mt-3" />
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
        <div class="mt-3"><x-azione :url="route('impostazioni.accessi.prova', 'google')">Controlla il servizio</x-azione></div>
    </x-scheda>

    <x-scheda titolo="SPID e CIE con il gateway del Ministero">
        <p>È la strada più semplice. Passa dal Gateway delle Identità del Ministero, riservato alle scuole statali sede di direttivo. Il dirigente aderisce dal SIDI, in Gestione Aggregazione Scuola, poi in Gestione Client crea un client e ne riporta qui i dati. Si confronta solo il codice fiscale: entra chi ha lo stesso codice nella propria utenza o scheda. Chi ha più utenze, per esempio docente e genitore, sceglie quale usare.</p>
        <form method="post" action="{{ route('impostazioni.accessi.fornitore', 'spid') }}" autocomplete="off">@csrf @method('put')<div class="row">
            <x-campo nome="spid_client" etichetta="Client ID" :valore="impostazione('spid_client')" />
            <x-campo nome="spid_segreto" etichetta="Secret" tipo="password" autocomplete="new-password" :aiuto="Segreti::leggi('spid_segreto') ? 'Già salvato: scrivi solo per sostituirlo.' : 'Il SIDI lo mostra una volta sola.'" />
            <x-campo nome="spid_emittente" etichetta="Indirizzo del gateway" tipo="url" :valore="$emittente" />
            <div class="col-md-6"><p class="mb-1">Redirect uri da inserire nel SIDI:</p><code class="chiave">{{ OpenId::ritorno('spid') }}</code></div>
            <x-spunta nome="spid_attivo" etichetta="Mostra questo accesso nella pagina di ingresso" :valore="$spid" col="col-12 mt-3" />
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
        <div class="mt-3"><x-azione :url="route('impostazioni.accessi.prova', 'spid')">Controlla il servizio</x-azione></div>
    </x-scheda>

    <x-scheda titolo="SPID e CIE installati a scuola">
        <p>In alternativa al gateway, per le scuole che non possono usarlo. Serve chi gestisce il server: installa la libreria pubblica <a href="https://github.com/italia/spid-cie-php">spid-cie-php</a> su un indirizzo dedicato e fa accreditare la scuola da AgID e dal Ministero dell'Interno. I passaggi sono nella guida <code>guide/spid-cie-cns.md</code>.</p>
        <p>@if ($installata)Installata la versione <strong>{{ $versione }}</strong>.@if ($ultima && version_compare(ltrim($ultima, 'v'), ltrim((string) $versione, 'v'), '>')) <strong>È uscita la {{ $ultima }}:</strong> dal server esegui <code>php artisan registro:identita aggiorna</code>.@endif @if ($m = impostazione('spid_propria_metadati')) Elenco dei gestori aggiornato il @giorno($m).@endif @else<strong>Non ancora installata.</strong>@endif</p>
        <form method="post" action="{{ route('impostazioni.accessi.propria') }}">@csrf @method('put')<div class="row">
            <x-campo nome="spid_propria_indirizzo" etichetta="Indirizzo dedicato" tipo="url" :valore="impostazione('spid_propria_indirizzo')" aiuto="Per esempio https://accesso.scuola.edu.it" />
            <x-spunta nome="spid_propria_auto" etichetta="Installa da solo le nuove versioni" :valore="impostazione('spid_propria_auto') === '1'" aiuto="Altrimenti ricevi un avviso. Se un aggiornamento non riesce, resta la versione di prima." col="col-12" />
            <x-spunta nome="propria_attiva" etichetta="Mostra questo accesso nella pagina di ingresso" :valore="$propria" aiuto="Spegne quello con il gateway." col="col-12" />
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
    </x-scheda>

    <x-scheda titolo="CNS e Tessera Sanitaria">
        <p>Funziona solo da computer, con un lettore di smart card e il PIN. Il server deve avere un indirizzo dedicato che chiede il certificato della carta: vedi <code>guide/spid-cie-cns.md</code>. Se puoi scegliere, per le famiglie sono più comodi SPID e CIE.</p>
        <p>{{ $autorita ? 'Elenco dei certificatori aggiornato il '.$autorita->format('d/m/Y').'.' : 'L\'elenco dei certificatori non è ancora stato preparato.' }}</p>
        <form method="post" action="{{ route('impostazioni.accessi.cns') }}">@csrf @method('put')<div class="row">
            <x-campo nome="cns_indirizzo" etichetta="Indirizzo dedicato" tipo="url" :valore="impostazione('cns_indirizzo')" aiuto="Per esempio https://cns.scuola.edu.it" />
            <x-spunta nome="cns_attivo" etichetta="Mostra questo accesso nella pagina di ingresso" :valore="$cns" col="col-12" />
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
    </x-scheda>
</x-layout>
