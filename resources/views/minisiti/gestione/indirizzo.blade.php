<x-layout :titolo="'Indirizzo di '.$m->nome" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    @include('minisiti.gestione.nav')
    <x-scheda titolo="Indirizzo"><form method="post" action="{{ route('gestione-minisiti.indirizzo', $m) }}">@csrf @method('put')<div class="row">
        <x-campo nome="slug" etichetta="Dopo /minisiti/" :valore="$m->slug" maxlength="80" required aiuto="Se lo cambi, i collegamenti al vecchio indirizzo smettono di funzionare." />
        <x-campo nome="dominio" etichetta="Dominio apposito" :valore="$m->dominio" maxlength="190" :placeholder="$proposto ?? 'erasmus.scuola.edu.it'" :aiuto="$proposto && $m->dominio !== $proposto ? 'Il DNS è già pronto per '.$proposto.'.' : 'Facoltativo. Apre direttamente il minisito, senza /minisiti.'" />
    </div><button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>
    @if ($m->dominio)<x-scheda titolo="Verifica del dominio">
        <p>@if ($m->dominio_verificato_il)<strong>{{ $m->dominio }}</strong> porta a questo server: controllato il {{ $m->dominio_verificato_il->format('d/m/Y \a\l\l\e H:i') }}.@else<strong>{{ $m->dominio }}</strong> non è ancora verificato.@endif</p>
        <div class="d-flex flex-wrap gap-2"><x-azione :url="route('gestione-minisiti.verifica', $m)" classe="btn btn-outline-primary btn-sm">Verifica ora</x-azione>
            @if ($m->dominio_verificato_il)<a class="btn btn-outline-primary btn-sm" href="{{ $m->urlDominio() }}" rel="noopener">Apri {{ $m->dominio }}</a>
                <x-azione :url="route('gestione-minisiti.principale', $m)" metodo="put" :dati="['principale' => $m->dominio_principale ? 0 : 1]" :conferma="$m->dominio_principale ? null : 'Mandare tutti i visitatori su '.$m->dominio.'? Prima controlla che si apra, con il lucchetto di HTTPS.'" classe="btn btn-primary btn-sm">{{ $m->dominio_principale ? 'Usa di nuovo /minisiti/'.$m->slug : 'Usa come indirizzo principale' }}</x-azione>@endif</div>
        <p class="small mt-3 mb-0">La verifica legge solo il DNS. Il certificato HTTPS va provato aprendo il dominio. @if ($m->dominio_principale)Chi apre /minisiti/{{ $m->slug }} viene mandato sul dominio.@else Finché non diventa quello principale, i motori di ricerca considerano ufficiale /minisiti/{{ $m->slug }}.@endif</p>
    </x-scheda>@endif
    <x-scheda titolo="Come si collega un dominio">@if ($proposto)<p>Per gli indirizzi che finiscono con {{ impostazione('dominio_scuola') }} il DNS è già a posto: basta premere "Verifica ora".</p>@endif<ol class="mb-0">
        <li><strong>DNS.</strong> Chi gestisce il dominio crea un record CNAME da <code>{{ $m->dominio ?: 'erasmus.scuola.edu.it' }}</code> a <code>{{ $principale }}</code>. Per un dominio senza prefisso (scuola.it) serve invece un record A, e AAAA se il server usa IPv6, con l'indirizzo IP del server.</li>
        <li><strong>Server web.</strong> Chi gestisce il server aggiunge il dominio al sito del registro: in Apache con <code>ServerAlias</code>, in Nginx nella riga <code>server_name</code>. La cartella pubblica resta la stessa.</li>
        <li><strong>HTTPS.</strong> Il certificato deve comprendere anche il nuovo dominio.</li>
        <li><strong>Qui.</strong> Premi "Verifica ora", apri il dominio e, se tutto funziona, usalo come indirizzo principale.</li>
    </ol></x-scheda>
</x-layout>
