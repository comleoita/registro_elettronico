@use('App\Services\Posta')
@use('App\Services\Telegram')
@use('App\Support\Segreti')
<x-layout titolo="Email, Telegram e avvisi">
    <p>Gli avvisi compaiono sempre nel registro. Configurando email o Telegram ogni utente può scegliere dal suo profilo quali ricevere anche lì.</p>
    @if ($ferma)
        <div class="alert alert-warning"><strong>I lavori automatici non sono attivi{{ $ultima ? ' dal '.$ultima->format('d/m/Y H:i') : '' }}.</strong> Senza, email, Telegram, avvisi dell'agenda e password dimenticata non partono. Sul server va eseguito ogni minuto <code>php artisan schedule:run</code>: le istruzioni sono nel README.</div>
    @else<p class="small">Lavori automatici attivi: ultima esecuzione alle {{ $ultima->format('H:i') }}.</p>@endif

    <x-scheda titolo="Quando avvisare"><form method="post" action="{{ route('impostazioni.notifiche.orari') }}">@csrf @method('put')<div class="row">
        <x-campo nome="ora" etichetta="Ora del riepilogo delle circolari" tipo="time" :valore="impostazione('notifiche_ora_riepilogo', '14:00')" required aiuto="Un solo messaggio al giorno, con le circolari non ancora lette." />
        <x-campo nome="ritardo" etichetta="Attesa per compiti e verifiche (minuti)" tipo="number" min="0" max="1440" :valore="impostazione('notifiche_ritardo_agenda', $ritardo)" required aiuto="Se il docente corregge o elimina entro questo tempo, si avvisa una sola volta o per niente." />
    </div><button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>

    <x-scheda titolo="Email">
        <p>{{ $posta ? 'Invio attivo.' : 'Invio non attivo: compila i dati forniti dal gestore della posta della scuola.' }}</p>
        <form method="post" action="{{ route('impostazioni.notifiche.posta') }}" autocomplete="off">@csrf @method('put')<div class="row">
            <x-campo nome="posta_host" etichetta="Server di posta in uscita (SMTP)" :valore="impostazione('posta_host')" required />
            <x-campo nome="posta_porta" etichetta="Porta" tipo="number" min="1" max="65535" :valore="impostazione('posta_porta', '587')" col="col-md-2" required />
            <x-scelta nome="posta_protezione" etichetta="Protezione" :opzioni="Posta::PROTEZIONI" :valore="impostazione('posta_protezione', 'starttls')" col="col-md-4" />
            <x-campo nome="posta_utente" etichetta="Nome utente" :valore="impostazione('posta_utente')" autocomplete="off" />
            <x-campo nome="posta_password" etichetta="Password" tipo="password" autocomplete="new-password" :aiuto="Segreti::leggi('posta_password') ? 'Già salvata: scrivi solo per sostituirla.' : null" />
            <x-campo nome="posta_mittente" etichetta="Indirizzo del mittente" tipo="email" :valore="impostazione('posta_mittente')" required />
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
        @if ($posta)
            <form method="post" action="{{ route('impostazioni.notifiche.provaPosta') }}" class="mt-4">@csrf<div class="row align-items-end"><x-campo nome="destinatario" etichetta="Invia una prova a" tipo="email" :valore="auth()->user()->email" required /><div class="col-md-4 mb-4"><button class="btn btn-outline-primary btn-sm">Invia la prova</button></div></div></form>
        @endif
        @if (impostazione('posta_host'))<x-azione :url="route('impostazioni.notifiche.posta')" metodo="put" :dati="['spegni' => 1]" conferma="Eliminare la configurazione delle email, password compresa?" classe="btn btn-link btn-xs">Elimina la configurazione</x-azione> @endif
    </x-scheda>

    <x-scheda titolo="Telegram">
        <p>{{ $telegram ? 'Bot attivo: @'.impostazione('telegram_bot').'.' : 'Crea un bot scrivendo a @BotFather su Telegram e incolla qui il token che ricevi.' }}</p>
        <form method="post" action="{{ route('impostazioni.notifiche.telegram') }}" autocomplete="off">@csrf @method('put')<div class="row">
            <x-campo nome="telegram_token" etichetta="Token del bot" tipo="password" autocomplete="new-password" :required="! $telegram" :aiuto="$telegram ? 'Già salvato: scrivi solo per sostituirlo.' : null" />
            <x-scelta nome="telegram_modo" etichetta="Ricezione dei collegamenti" :opzioni="Telegram::MODI" :valore="impostazione('telegram_modo', 'lettura')" :aiuto="$https ? null : 'La ricezione immediata richiede un indirizzo HTTPS in APP_URL.'" />
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
        @if ($telegram)<div class="mt-4 d-flex flex-wrap gap-2">
            @if ($collegato)<x-azione :url="route('impostazioni.notifiche.provaTelegram')" classe="btn btn-outline-primary btn-sm">Invia una prova al mio Telegram</x-azione>@else<span>Per una prova <a href="{{ route('profilo.show') }}#avvisi">collega il tuo Telegram dal profilo</a>.</span> @endif
            <x-azione :url="route('impostazioni.notifiche.telegram')" metodo="put" :dati="['spegni' => 1]" conferma="Eliminare la configurazione del bot, token compreso?" classe="btn btn-link btn-xs">Elimina la configurazione</x-azione></div> @endif
        <p class="small text-secondary mt-3 mb-0">Telegram è un servizio esterno all'Unione europea: prima di attivarlo valuta l'informativa alle famiglie con il responsabile della protezione dei dati.</p>
    </x-scheda>
</x-layout>
