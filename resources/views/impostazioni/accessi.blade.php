@use('App\Services\OpenId')
@use('App\Support\Segreti')
<x-layout titolo="Accessi e sicurezza">
    @if (! $stessoIndirizzo)<div class="alert alert-warning">L'indirizzo del registro impostato sul server (APP_URL) è <strong>{{ config('app.url') }}</strong>, diverso da quello che stai usando. Va corretto: gli accessi esterni e i collegamenti nelle email usano quello.</div>@endif

    <x-scheda titolo="Codice temporaneo"><form method="post" action="{{ route('impostazioni.accessi.codice') }}">@csrf @method('put')
        <p>Ogni utente può attivarlo dal profilo. Qui scegli per chi è obbligatorio: al prossimo accesso dovrà configurarlo prima di continuare.</p>
        <div class="row">@foreach ($ruoli as $k => $n)<x-spunta nome="ruoli[]" :val="$k" :etichetta="$n" :valore="in_array($k, $obbligatori, true)" col="col-md-4" />@endforeach</div>
        <hr>
        <div class="row"><x-spunta nome="non_con_spid" etichetta="Non chiederlo a chi entra con SPID, CIE o eIDAS" :valore="impostazione('due_fattori_non_con_spid', '1') === '1'" col="col-12" /></div>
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

    <x-scheda titolo="SPID, CIE ed eIDAS">
        <p>Passa dal Gateway delle Identità del Ministero, riservato alle scuole statali sede di direttivo. Il dirigente aderisce dal SIDI, in Gestione Aggregazione Scuola, poi in Gestione Client crea un client e ne riporta qui i dati. Si confronta solo il codice fiscale: entra chi ha lo stesso codice nella propria utenza o scheda. Chi ha più utenze, per esempio docente e genitore, sceglie quale usare.</p>
        <form method="post" action="{{ route('impostazioni.accessi.fornitore', 'spid') }}" autocomplete="off">@csrf @method('put')<div class="row">
            <x-campo nome="spid_client" etichetta="Client ID" :valore="impostazione('spid_client')" />
            <x-campo nome="spid_segreto" etichetta="Secret" tipo="password" autocomplete="new-password" :aiuto="Segreti::leggi('spid_segreto') ? 'Già salvato: scrivi solo per sostituirlo.' : 'Il SIDI lo mostra una volta sola.'" />
            <x-campo nome="spid_emittente" etichetta="Indirizzo del gateway" tipo="url" :valore="$emittente" />
            <div class="col-md-6"><p class="mb-1">Redirect uri da inserire nel SIDI:</p><code class="chiave">{{ OpenId::ritorno('spid') }}</code></div>
            <x-spunta nome="spid_attivo" etichetta="Mostra questo accesso nella pagina di ingresso" :valore="$spid" col="col-12 mt-3" />
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
        <div class="mt-3"><x-azione :url="route('impostazioni.accessi.prova', 'spid')">Controlla il servizio</x-azione></div>
    </x-scheda>
</x-layout>
