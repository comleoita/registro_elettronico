@use('App\Services\Cloudflare')
<x-layout titolo="Dominio della scuola">
    <x-scheda titolo="Il dominio"><form method="post" action="{{ route('impostazioni.dominio.cerca') }}">@csrf<div class="row">
        <x-campo nome="dominio" etichetta="Dominio della scuola" :valore="$zona ?? $proposto" maxlength="190" placeholder="scuola.edu.it" required aiuto="Il registro chiede al DNS chi lo gestisce. Non cambia niente." />
    </div><button class="btn btn-primary btn-sm">{{ $zona ? 'Controlla di nuovo' : 'Controlla' }}</button></form>
        @if ($zona)<p class="mt-3 mb-0">@if ($dns['gestore'])Il DNS di <strong>{{ $zona }}</strong> è gestito da <strong>{{ $dns['gestore'] }}</strong>.@elseif ($dns['server'])Il DNS di <strong>{{ $zona }}</strong> è su <code>{{ implode(', ', $dns['server']) }}</code>.@else Il DNS ora non risponde per <strong>{{ $zona }}</strong>.@endif</p>@endif
    </x-scheda>
    @if ($zona)
    <x-scheda titolo="Configurazione consigliata">
        @if ($locale)<div class="alert alert-warning">Il registro ora si apre da <strong>{{ $principale ?: 'un indirizzo locale' }}</strong>, quindi non è ancora sul server definitivo. Scrivi l'indirizzo IP del server su cui lo installerai, non quello di questo computer.</div>@endif
        <form method="post" action="{{ route('impostazioni.dominio.salva') }}">@csrf @method('put')<div class="row">
            <x-campo nome="registro" etichetta="Indirizzo del registro" :valore="impostazione('dominio_registro')" required maxlength="190" />
            <x-campo nome="ip" etichetta="Indirizzo IP del server" :valore="impostazione('dominio_ip')" required maxlength="15" placeholder="203.0.114.10" :aiuto="impostazione('dominio_ip') && ! $locale ? 'Controlla che sia quello del server del registro.' : 'Lo trovi nel pannello del fornitore del server.'" />
            <x-spunta nome="sito" :etichetta="'Sito della scuola: '.$zona.' e www.'.$zona" :valore="impostazione('dominio_sito') === '1'" :aiuto="$sitoAttivo ? 'Se oggi c\'è un altro sito, lo sostituisce: prima controlla che il nuovo sia completo.' : 'Il sito in questo registro è spento: attivalo solo se vuoi usarlo al posto di quello attuale.'" col="col-12" />
            <x-spunta nome="minisiti" :etichetta="'Indirizzi dei minisiti: *.'.$zona" :valore="impostazione('dominio_minisiti') === '1'" :aiuto="'Ogni minisito avrà il suo, per esempio erasmus.'.$zona.'. I nomi che esistono già, come www o la posta, restano come sono.'" col="col-12" />
            <x-spunta nome="cns" :etichetta="'Solo l\'accesso con la CNS: cns.'.$zona" :valore="impostazione('dominio_cns') === '1'" aiuto="Non serve se è attiva la voce precedente." col="col-12" />
        </div><button class="btn btn-outline-primary btn-sm">Salva</button></form>
        @if ($record)<div class="table-responsive mt-4"><table class="table table-sm mb-0"><caption class="visually-hidden">Record DNS consigliati</caption><thead><tr><th scope="col">Tipo</th><th scope="col">Nome</th><th scope="col">Valore</th><th scope="col">A cosa serve</th></tr></thead><tbody>
            @foreach ($record as $r)<tr><td>A</td><td><code>{{ $r['nome'] }}</code></td><td><code>{{ $r['valore'] }}</code></td><td>{{ $r['perche'] }}</td></tr>@endforeach
        </tbody></table></div>@endif
    </x-scheda>
    @if ($record && $dns['cloudflare'])<x-scheda titolo="Crea i record su Cloudflare">
        <ol><li>Apri Cloudflare ed entra con l'account che gestisce il dominio. Il registro non vede la password.<br><a class="btn btn-primary btn-sm my-2" href="{{ Cloudflare::creaToken() }}" target="_blank" rel="noopener noreferrer">Apri Cloudflare <span class="visually-hidden">(nuova scheda)</span></a></li>
            <li>I permessi sono già scelti. In "Zone Resources" scegli "Specific zone" e poi <strong>{{ $zona }}</strong>. Conferma e copia il token.</li>
            <li>Incollalo qui. Prima di cambiare qualcosa vedrai l'elenco delle modifiche.</li></ol>
        <form method="post" action="{{ route('impostazioni.dominio.collega') }}" autocomplete="off">@csrf<div class="row"><x-campo nome="token" etichetta="Token di Cloudflare" tipo="password" autocomplete="off" required aiuto="Si usa una volta sola e non viene conservato." /></div><button class="btn btn-primary btn-sm">Mostra le modifiche</button></form>
    </x-scheda>@elseif ($record)<x-scheda titolo="Crea i record a mano"><p class="mb-0">Aggiungi i record della tabella nel pannello {{ $dns['gestore'] ? 'di '.$dns['gestore'] : 'di chi gestisce il dominio' }}. Non toccare quelli già presenti, soprattutto quelli della posta (MX e TXT).</p></x-scheda>@endif
    @if ($record)<x-scheda titolo="Controllo e server">
        <p>@if (impostazione('dominio_pronto') === '1')I record sono a posto.@if (impostazione('dominio_minisiti') === '1') Ogni nuovo minisito riceve da solo il suo indirizzo.@endif @else Quando i record sono stati creati, controlla che rispondano.@endif</p>
        <x-azione :url="route('impostazioni.dominio.verifica')" classe="btn btn-outline-primary btn-sm">Controlla i record</x-azione>
        @if ($altri)<p class="mt-3 mb-0">Sito e registro stanno insieme: l'indirizzo vero è <strong>{{ $nuovo }}</strong>. Da <strong>{{ impostazione('dominio_registro') }}</strong> si arriva subito alla pagina di accesso.</p>@endif
        <h3 class="h6 mt-4">Da fare una volta sul server</h3>
        <ul class="mb-0">
            @if ($principale !== $nuovo)<li>Nel file <code>.env</code>: <code>APP_URL=https://{{ $nuovo }}</code></li>@endif
            @if (! $noti && impostazione('dominio_minisiti') === '1')<li>Nel file <code>.env</code>: <code>REGISTRO_HOST={{ implode(',', $altri ?: [$nuovo]) }}</code>. Senza questa riga anche un nome inventato aprirebbe il registro.</li>@endif
            @if (impostazione('dominio_minisiti') === '1')<li>Nel server web, i nomi: <code>ServerAlias {{ $zona }} *.{{ $zona }}</code> in Apache, <code>server_name {{ $zona }} *.{{ $zona }};</code> in Nginx.</li>@endif
            <li>Un certificato HTTPS valido per @if (impostazione('dominio_minisiti') === '1')<code>{{ $zona }}</code> e <code>*.{{ $zona }}</code>@else{{ implode(' e ', array_column($record, 'nome')) }}@endif.</li>
            @if (impostazione('dominio_minisiti') === '1' || impostazione('dominio_cns') === '1')<li>Per la CNS serve anche un sito a parte sul server, che chieda la carta. Poi scrivi <code>https://cns.{{ $zona }}</code> in <a href="{{ route('impostazioni.accessi') }}">Accessi e sicurezza</a>.</li>@endif
        </ul>
    </x-scheda>@endif
    @endif
</x-layout>
