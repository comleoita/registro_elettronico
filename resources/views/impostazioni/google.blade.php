@use('App\Models\Google\Azione')
@use('App\Services\Google\Directory')
@use('App\Services\OpenId')
@use('App\Support\Segreti')
<x-layout titolo="Google Workspace" :percorso="['Accessi e sicurezza' => route('impostazioni.accessi')]">
    <x-scheda titolo="Chi gestisce l'accesso?"><form method="post" action="{{ route('impostazioni.google.modo') }}">@csrf @method('put')
        @foreach (['no' => ['Accessi separati', 'Registro e Google hanno ognuno la propria password.'], 'google' => ['Google', 'Nella pagina di ingresso del registro compare "Entra con Google". La password è quella di Google.'], 'registro' => ['Il registro', 'Chi entra in Google viene mandato alla pagina di accesso del registro, con password, codice temporaneo, SPID o CIE.']] as $k => [$n, $testo])
            <div class="form-check"><input type="radio" id="modo-{{ $k }}" name="modo" value="{{ $k }}" @checked(old('modo', $modo) === $k)><label for="modo-{{ $k }}"><strong>{{ $n }}</strong><br><small class="text-secondary">{{ $testo }}</small></label></div>
        @endforeach
        <button class="btn btn-primary btn-sm mt-2">Salva</button></form>
        <p class="small text-secondary mt-3 mb-0">Le due strade sono alternative. Quale scegliere: Google se tutti hanno già l'account e lo usano; il registro se vuoi una sola password da gestire, anche con SPID e CIE.</p>
    </x-scheda>

    <x-pannello titolo="Dati per entrare nel registro con Google" :aperto="$modo === 'google' || $errors->hasAny(['google_client', 'google_segreto', 'google_domini'])">
        <p>Entra solo chi ha un account dei domini indicati e la stessa email nella propria utenza. Non si creano mai nuove utenze.</p>
        <form method="post" action="{{ route('impostazioni.accessi.fornitore', 'google') }}" autocomplete="off">@csrf @method('put')<input type="hidden" name="google_attivo" value="{{ $modo === 'google' ? 1 : 0 }}"><div class="row">
            <x-campo nome="google_client" etichetta="ID client" :valore="impostazione('google_client')" />
            <x-campo nome="google_segreto" etichetta="Client secret" tipo="password" autocomplete="new-password" :aiuto="Segreti::leggi('google_segreto') ? 'Già salvato: scrivi solo per sostituirlo.' : null" />
            <x-campo nome="google_domini" etichetta="Domini della scuola" :valore="impostazione('google_domini')" aiuto="Per esempio scuola.edu.it. Più domini si separano con una virgola." />
            <div class="col-md-6"><p class="mb-1">Indirizzo di ritorno da indicare a Google:</p><code class="chiave">{{ OpenId::ritorno('google') }}</code></div>
        </div><button class="btn btn-primary btn-sm">Salva</button></form><div class="mt-3"><x-azione :url="route('impostazioni.accessi.prova', 'google')">Controlla il servizio</x-azione></div>
    </x-pannello>
    <x-pannello titolo="Dati per entrare in Google con il registro" :aperto="$modo === 'registro'">
        <p>{{ $servizio ? 'Google è già fra i servizi collegati'.($servizio->ritorni ? '.' : ', ma manca il suo indirizzo di ritorno.') : 'Google non è ancora fra i servizi collegati.' }} Lì trovi i passaggi, le chiavi e l'abbinamento degli account.</p><a class="btn btn-outline-primary btn-sm" href="{{ route('impostazioni.servizi.index') }}">Servizi collegati</a>
    </x-pannello>

    <x-scheda titolo="Account e gruppi per classe">
        <p>Il registro porta in Google le classi di quest'anno: un'unità organizzativa e un gruppo per gli studenti di ogni classe, un gruppo per i suoi docenti, e i gruppi di tutti gli studenti, i docenti e gli ATA. I genitori non ci sono mai.</p>
        <ul class="small"><li>Nessun account viene eliminato o sospeso; gli amministratori di Google non vengono spostati.</li><li>I gruppi già presenti e creati da altri non vengono toccati.</li><li>Prima di ogni modifica vedi l'elenco completo.</li></ul>
        @if ($configurata)
            <p>Persone con un account associato: {{ $associati }}. @if ($calcolato)Ultimo confronto: {{ \Illuminate\Support\Carbon::parse($calcolato)->format('d/m/Y H:i') }}.@endif</p>
            <x-azione :url="route('impostazioni.google.calcola')" classe="btn btn-primary btn-sm">Calcola le differenze</x-azione>
            @foreach (Azione::TIPI as $t => $nome)@if ($g = $azioni[$t] ?? null)<details class="mt-3"><summary><strong>{{ $nome }}: {{ $g->count() }}</strong>@if ($n = $g->where('stato', 'errore')->count()) <span class="badge bg-danger">{{ $n }} non riuscite</span>@endif</summary><ul class="small mt-2">@foreach ($g->sortBy(fn ($a) => $a->stato !== 'errore')->take(300) as $a)<li>{{ $a->testo }}@if ($a->errore) <strong>({{ $a->errore }})</strong>@endif</li>@endforeach @if ($g->count() > 300)<li>e altre {{ $g->count() - 300 }}</li>@endif</ul></details>@endif @endforeach
            @if ($restano)<form class="mt-3" method="post" action="{{ route('impostazioni.google.applica') }}" data-archivia>@csrf<button class="btn btn-primary btn-sm">Applica {{ $restano }} modifiche</button><progress class="w-100 mt-3" max="{{ $restano }}" value="0" hidden aria-label="Avanzamento"></progress><p class="mb-0 mt-2" data-stato role="status"></p></form>@endif
            @if ($password)<div class="alert alert-info mt-3">Ci sono le password temporanee di {{ $password }} nuovi account. Si scaricano una volta sola. <form method="post" action="{{ route('impostazioni.google.password') }}" class="d-inline">@csrf<button class="btn btn-outline-primary btn-xs">Scarica</button></form></div>@endif
        @endif
    </x-scheda>
    <x-pannello titolo="Collegamento per account e gruppi" :aperto="! $configurata || $errors->hasAny(['chiave', 'google_admin', 'sso_dominio', 'google_unita'])">
        <ol class="small"><li>In <a href="https://console.cloud.google.com/">Google Cloud</a> crea un progetto, attiva "Admin SDK API", crea un account di servizio e scarica la sua chiave JSON.</li>
            <li>Nella <a href="https://admin.google.com/">console di amministrazione</a> apri Sicurezza, Controllo accessi e dati, Controlli API, Delega a livello di dominio e aggiungi l'ID client{{ $chiave ? '' : ' scritto nella chiave' }} @if ($chiave)<code class="chiave">{{ $chiave }}</code>@endif con questi ambiti: <code class="chiave">{{ implode(',', Directory::AMBITI) }}</code></li></ol>
        <form method="post" action="{{ route('impostazioni.google.collega') }}" enctype="multipart/form-data">@csrf @method('put')<div class="row">
            <x-campo nome="chiave" etichetta="Chiave JSON dell'account di servizio" tipo="file" accept=".json,application/json" :aiuto="$chiave ? 'Già salvata: carica solo per sostituirla.' : 'Si conserva cifrata.'" />
            <x-campo nome="google_admin" etichetta="Amministratore di Google" tipo="email" :valore="impostazione('google_admin')" aiuto="Il registro agisce per suo conto. Meglio uno dedicato, che gestisca solo utenti, gruppi e unità." required />
            <x-campo nome="sso_dominio" etichetta="Dominio" :valore="impostazione('sso_dominio')" aiuto="Per esempio scuola.edu.it" required />
            <x-campo nome="google_unita" etichetta="Unità principale" :valore="impostazione('google_unita')" aiuto="Dove creare Studenti, Docenti e ATA. Vuoto: al primo livello." />
            <x-spunta nome="google_sposta" etichetta="Sposta gli account nella propria unità" :valore="impostazione('google_sposta', '1') === '1'" aiuto="Cambiando unità cambiano le regole di Google che si applicano all'account." col="col-12" />
            <x-spunta nome="google_crea" etichetta="Crea gli account che mancano" :valore="impostazione('google_crea') === '1'" aiuto="Con una password temporanea da consegnare." col="col-12" />
            <x-spunta nome="google_ogni_notte" etichetta="Aggiorna da solo ogni notte" :valore="impostazione('google_ogni_notte') === '1'" aiuto="Se le modifiche sono molte si ferma e ti avvisa." col="col-12" />
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
    </x-pannello>
</x-layout>
