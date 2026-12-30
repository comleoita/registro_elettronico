@use('App\Services\Telegram')
@use('App\Services\Sms')
@use('App\Support\Segreti')
<x-layout titolo="Avvisi, Telegram e SMS">
    <p>Gli avvisi compaiono sempre nel registro. Configurando email, Telegram o SMS ogni utente può scegliere dal suo profilo quali ricevere anche lì.</p>
    @if ($ferma)
        <div class="alert alert-warning"><strong>I lavori automatici non sono attivi{{ $ultima ? ' dal '.$ultima->format('d/m/Y H:i') : '' }}.</strong> Senza, email, Telegram, avvisi dell'agenda e password dimenticata non partono. Sul server va eseguito ogni minuto <code>php artisan schedule:run</code>: le istruzioni sono nel README.</div>
    @else<p class="small">Lavori automatici attivi: ultima esecuzione alle {{ $ultima->format('H:i') }}.</p>@endif

    <x-scheda titolo="Quando avvisare"><form method="post" action="{{ route('impostazioni.notifiche.orari') }}">@csrf @method('put')<div class="row">
        <x-campo nome="ora" etichetta="Ora del riepilogo delle circolari" tipo="time" :valore="impostazione('notifiche_ora_riepilogo', '14:00')" required aiuto="Un solo messaggio al giorno, con le circolari non ancora lette." />
        <x-campo nome="ritardo" etichetta="Attesa per compiti e verifiche (minuti)" tipo="number" min="0" max="1440" :valore="impostazione('notifiche_ritardo_agenda', $ritardo)" required aiuto="Se il docente corregge o elimina entro questo tempo, si avvisa una sola volta o per niente." />
    </div><button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>

    <x-scheda titolo="Email"><x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('impostazioni.posta') }}">Posta elettronica</a></x-slot:azioni>
        <p class="mb-0">{{ $posta ? 'Invio attivo: gli avvisi partono dalla casella ordinaria della scuola.' : 'Invio non attivo: configura la casella ordinaria della scuola.' }}</p>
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

    <x-scheda titolo="SMS" id="sms">
        <p>{{ $sms ? 'Servizio attivo.' : 'Servono un contratto con un fornitore di SMS e i dati della sua API: indirizzo, chiave e nomi dei campi.' }} Ogni messaggio ha un costo: arriva solo a chi lo chiede dal profilo e solo per gli avvisi scelti qui.</p>
        <form method="post" action="{{ route('impostazioni.notifiche.sms') }}" autocomplete="off">@csrf @method('put')<div class="row">
            <x-campo nome="sms_url" etichetta="Indirizzo del servizio" tipo="url" col="col-12" :valore="impostazione('sms_url')" required placeholder="https://" />
            <x-scelta nome="sms_accesso" etichetta="Come si presenta la chiave" :opzioni="Sms::ACCESSI" :valore="impostazione('sms_accesso', 'bearer')" required />
            <x-campo nome="sms_chiave" etichetta="Chiave" tipo="password" autocomplete="new-password" :required="! $sms" :aiuto="$sms ? 'Già salvata: scrivi solo per sostituirla.' : null" />
            <x-campo nome="sms_intestazione" etichetta="Nome dell'intestazione" :valore="impostazione('sms_intestazione')" aiuto="Solo per la chiave in un'intestazione a scelta, per esempio X-Api-Key." />
            <x-scelta nome="sms_formato" etichetta="Formato della richiesta" :opzioni="Sms::FORMATI" :valore="impostazione('sms_formato', 'json')" required />
            <x-campo nome="sms_campo_numero" etichetta="Campo del numero" col="col-md-4" :valore="impostazione('sms_campo_numero', 'to')" required />
            <x-campo nome="sms_campo_testo" etichetta="Campo del testo" col="col-md-4" :valore="impostazione('sms_campo_testo', 'text')" required />
            <x-campo nome="sms_campo_mittente" etichetta="Campo del mittente" col="col-md-4" :valore="impostazione('sms_campo_mittente', 'from')" />
            <x-campo nome="sms_mittente" etichetta="Mittente" :valore="impostazione('sms_mittente')" maxlength="16" aiuto="Un numero, oppure il nome registrato presso il fornitore." />
            <x-campo nome="sms_massimo" etichetta="Massimo di SMS al giorno" tipo="number" min="1" max="20000" :valore="impostazione('sms_massimo', '200')" required />
            <fieldset class="col-12 mb-4"><legend class="h6">Avvisi per cui si può chiedere l'SMS</legend><div class="mensa-giorni">@foreach (\App\Services\Notifiche::EVENTI as $k => $e)@continue(in_array($k, Sms::ESCLUSI, true))<label><input type="checkbox" name="sms_eventi[]" value="{{ $k }}" @checked(in_array($k, (array) old('sms_eventi', Sms::eventi()), true))> {{ $e[0] }}</label>@endforeach</div></fieldset>
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
        @if ($sms)
            <form method="post" action="{{ route('impostazioni.notifiche.provaSms') }}" class="row align-items-end mt-4">@csrf<x-campo nome="numero" etichetta="Numero per la prova" tipo="tel" col="col-md-4" required /><div class="col-md-4 mb-4"><button class="btn btn-outline-primary btn-sm">Invia una prova</button></div></form>
            <x-azione :url="route('impostazioni.notifiche.sms')" metodo="put" :dati="['spegni' => 1]" conferma="Spegnere gli SMS ed eliminare la chiave?" classe="btn btn-link btn-xs">Elimina la configurazione</x-azione>
        @endif
    </x-scheda>
</x-layout>
