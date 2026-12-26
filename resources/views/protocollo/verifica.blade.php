<x-layout titolo="Verifica di un documento">
    <div class="row justify-content-center"><div class="col-lg-8">
        @if ($cercato && ! $d)<div class="alert alert-danger" role="alert"><strong>Documento non trovato.</strong> Il codice non corrisponde a nessun documento di questa scuola. Controlla di averlo scritto bene.</div>@endif
        @if ($d)
            <div class="alert {{ $r->annullata_il ? 'alert-danger' : 'alert-success' }}" role="status"><strong>{{ $r->annullata_il ? 'Protocollo annullato: il documento non è più valido.' : 'Il documento esiste ed è protocollato dalla scuola.' }}</strong></div>
            <x-scheda><dl class="row mb-0">
                <dt class="col-sm-4">Scuola</dt><dd class="col-sm-8">{{ impostazione('istituto_nome') }}</dd>
                <dt class="col-sm-4">Protocollo</dt><dd class="col-sm-8">n. {{ $r->numero_completo }} del {{ $r->registrata_il->format('d/m/Y') }}</dd>
                <dt class="col-sm-4">Oggetto</dt><dd class="col-sm-8">{{ $apre ? $r->oggetto : 'Documento riservato' }}</dd>
                <dt class="col-sm-4">Impronta</dt><dd class="col-sm-8 impronta">SHA-256 {{ $d->sha256 }}</dd></dl>
                @if ($apre)<p class="mt-3">Confronta la tua copia con l'originale: devono essere uguali.</p><a class="btn btn-primary" href="{{ route('verifica.originale', $codice) }}">Apri l'originale</a>
                @elseif (! $r->annullata_il)<p class="mt-3 mb-0">Il contenuto è riservato: lo vede solo chi ha il permesso, dopo l'accesso al registro.</p>@endif</x-scheda>
        @endif
        @if ($dati)
            <div class="alert alert-success" role="status"><strong>I codici sono autentici.</strong> Li ha firmati questa scuola.</div>
            <x-scheda><dl class="row mb-0"><dt class="col-sm-4">Scuola</dt><dd class="col-sm-8">{{ $dati['ente'] }}</dd><dt class="col-sm-4">Protocollo</dt><dd class="col-sm-8">n. {{ $dati['prot'] }}, {{ \Illuminate\Support\Carbon::parse($dati['data'])->format('d/m/Y H:i') }}</dd><dt class="col-sm-4">Impronta</dt><dd class="col-sm-8 impronta">SHA-256 {{ $dati['sha256'] }}</dd></dl></x-scheda>
        @endif
        <x-scheda :titolo="$cercato || $dati ? 'Controlla un altro documento' : null"><form method="post" action="{{ route('verifica.form') }}">@csrf
            <div class="row"><x-campo nome="codice" etichetta="Codice in fondo al documento" col="col-12" required maxlength="5000" autocomplete="off" aiuto="Oppure inquadra uno dei codici QR con il telefono." /></div>
            <button class="btn btn-primary">Verifica</button></form></x-scheda>
    </div></div>
</x-layout>
