<x-layout titolo="Esporta il sito" :percorso="['Sito web' => route('gestione-sito.index')]">
    @include('sito.gestione.nav')
    <p class="lead">I contenuti sono della scuola: puoi scaricarli tutti in qualsiasi momento, anche per portarli altrove.</p>
    <p>Contenuti pubblici: {{ $conteggi['contenuti'] }}. File e immagini: {{ $conteggi['file'] }}, circa {{ number_format($conteggi['byte'] / 1048576, 1, ',', '.') }} MB.</p>
    <div class="row">
        <div class="col-lg-6"><x-scheda titolo="Copia completa"><p>Un archivio ZIP con pagine da aprire nel browser, immagini, documenti, un elenco per il foglio di calcolo e i dati in JSON. Va bene anche come copia di sicurezza.</p>
            <form method="post" action="{{ route('gestione-sito.esporta.scarica', 'zip') }}">@csrf<div class="row"><x-spunta nome="tutto" etichetta="Comprendi bozze e contenuti riservati" col="col-12 mb-3" /></div><button class="btn btn-primary btn-sm">Scarica lo ZIP</button></form></x-scheda></div>
        <div class="col-lg-6"><x-scheda titolo="Per WordPress"><p>In WordPress apri Strumenti, Importa, WordPress e carica questo file. Scegli di scaricare gli allegati: il sito deve essere in linea in quel momento.</p>
            <form method="post" action="{{ route('gestione-sito.esporta.scarica', 'wordpress') }}">@csrf<div class="row"><x-spunta nome="tutto" etichetta="Comprendi bozze e contenuti riservati" col="col-12 mb-3" /></div><button class="btn btn-primary btn-sm">Scarica per WordPress</button></form></x-scheda></div>
    </div>
    <p class="small">Albo online e Amministrazione trasparente non sono compresi: stanno nel protocollo. Nel file per WordPress non ci sono i minisiti: ognuno si esporta dalla sua scheda <strong>Esporta</strong>.</p>
    <x-scheda titolo="Lettura automatica">
        <p>Altri siti e programmi possono seguire da soli il sito con questi indirizzi, aggiornati in tempo reale e raccolti nella pagina pubblica <a href="{{ route('sito.dati') }}">Dati aperti</a>. Contengono solo ciò che è già pubblico.</p>
        @unless ($attivo)<div class="alert alert-info">Il sito è spento: gli indirizzi funzioneranno quando lo accendi.</div>@endunless
        @include('sito.parti.aperti')
        <p class="small mb-0">L'albo online non c'è, perché i suoi atti non devono finire nei motori di ricerca.</p>
    </x-scheda>
</x-layout>
