<x-layout titolo="Esporta il minisito" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    @include('minisiti.gestione.nav')
    <p class="lead">Scarica i contenuti di «{{ $m->nome }}», per conservarli o portarli altrove. Il resto del sito non è compreso.</p>
    <p>Contenuti pubblicati: {{ $conteggi['contenuti'] }}. File e immagini: {{ $conteggi['file'] }}, circa {{ number_format($conteggi['byte'] / 1048576, 1, ',', '.') }} MB.</p>
    <div class="row">
        <div class="col-lg-6"><x-scheda titolo="Copia completa"><p>Un archivio ZIP con pagine da aprire nel browser, immagini, documenti, un elenco per il foglio di calcolo e i dati in JSON. Va bene anche come copia di sicurezza.</p>
            <form method="post" action="{{ route('gestione-minisiti.esporta.scarica', [$m, 'zip']) }}">@csrf<div class="row"><x-spunta nome="tutto" etichetta="Comprendi le bozze" col="col-12 mb-3" /></div><button class="btn btn-primary btn-sm">Scarica lo ZIP</button></form></x-scheda></div>
        <div class="col-lg-6"><x-scheda titolo="Per WordPress"><p>In WordPress apri Strumenti, Importa, WordPress e carica questo file. Scegli di scaricare gli allegati: il minisito deve essere in linea in quel momento.</p>
            @unless ($m->visibile())<div class="alert alert-warning">Il minisito non è in linea: WordPress non potrebbe scaricare le immagini.</div>@endunless
            <form method="post" action="{{ route('gestione-minisiti.esporta.scarica', [$m, 'wordpress']) }}">@csrf<div class="row"><x-spunta nome="tutto" etichetta="Comprendi le bozze" col="col-12 mb-3" /></div><button class="btn btn-primary btn-sm">Scarica per WordPress</button></form></x-scheda></div>
    </div>
    <p class="small">In WordPress arrivano articoli, pagine, @if ($m->giornalino())rubriche, numeri in PDF @endif e immagini. L'aspetto, il menu e i giochi restano nella copia completa, nel file sito.json.</p>
</x-layout>
