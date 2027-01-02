{{-- Firma online: collegamento per l'azienda, poi firma del dirigente. $c, $s, $posta, $chiesta --}}
@php($l = $c->collegamenti->first())
@php($azienda = $c->dall_azienda)
<x-scheda titolo="Firma online">
    @if ($azienda)
        <p>L'azienda ha firmato il {{ $azienda->created_at->format('d/m/Y \a\l\l\e H:i') }}: {{ implode(', ', $azienda->firmeVerificate()) }}. <strong>Ora firma il dirigente</strong>, sullo stesso file.</p>
        @if ($chiesta)
            <p class="mb-0">La firma è stata chiesta al dirigente: la trova in <a href="{{ route('firma-tessera.elenco') }}">Documenti da firmare</a>.</p>
        @else
            <div class="d-flex flex-wrap gap-2">@if (modulo('firma'))<x-azione :url="route('scuola-lavoro.convenzioni.firma-dirigente', $c)" classe="btn btn-primary btn-sm">Chiedi la firma al dirigente</x-azione>@endif
                <a class="btn btn-outline-primary btn-sm" href="{{ route('scuola-lavoro.documento', $azienda) }}">Scarica il file dell'azienda</a></div>
            <p class="small text-secondary mt-3 mb-0">Si può anche firmare con un altro programma: scarica il file dell'azienda, fallo firmare al dirigente e caricalo qui con "Carica un file". Il registro controlla che contenga la firma dell'azienda e che l'altra sia proprio del dirigente.</p>
        @endif
    @elseif ($l?->aperto())
        <p>Collegamento per <strong>{{ $l->rappresentante }}</strong>, valido fino al {{ $l->scade_il->format('d/m/Y') }}. {{ $l->situazione }}.@if ($l->inviato_il) Inviato a {{ $l->inviato_a }} il {{ $l->inviato_il->format('d/m/Y \a\l\l\e H:i') }}.@endif</p>
        <div class="input-group mb-3"><input class="form-control" id="indirizzo-firma" value="{{ $l->indirizzo() }}" readonly aria-label="Collegamento per la firma"><button type="button" class="btn btn-primary" data-copia="#indirizzo-firma">Copia</button></div>
        <div class="d-flex flex-wrap gap-2">@if ($posta)<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#invia-collegamento">Invia per email</button>@endif
            <x-azione :url="route('scuola-lavoro.convenzioni.collegamento.annulla', $c)" metodo="delete" conferma="Il collegamento non si aprirà più. Annullarlo?" classe="btn btn-outline-danger btn-sm">Annulla il collegamento</x-azione></div>
        <p class="small text-secondary mt-3 mb-0">{{ $posta ? '' : 'La posta del registro non è configurata: copia il collegamento e invialo tu. ' }}Per entrare servono la partita IVA della struttura e il codice fiscale del legale rappresentante.</p>
        @if ($posta)<x-modale id="invia-collegamento" titolo="Invia il collegamento" :azione="route('scuola-lavoro.convenzioni.collegamento.email', $c)" salva="Invia"><x-campo nome="email" etichetta="Email" tipo="email" maxlength="160" :valore="$l->inviato_a ?? $s->email" col="col-12" required /></x-modale>@endif
    @else
        <p>Il legale rappresentante apre un collegamento riservato, scarica il PDF, lo firma con firma digitale, carta d'identità elettronica o CNS e lo ricarica. Poi firma il dirigente.</p>
        @if ($l)<p class="small text-secondary">Collegamento precedente: {{ $l->situazione }}.</p>@endif
        @if ($s->codice_fiscale)<button type="button" class="btn btn-primary btn-sm" data-modale="#collegamento">Crea il collegamento</button>
            <x-modale id="collegamento" titolo="Collegamento per la firma" :azione="route('scuola-lavoro.convenzioni.collegamento', $c)" salva="Crea">
                <x-campo nome="rappresentante" etichetta="Legale rappresentante" maxlength="120" :valore="$s->rappresentante" col="col-12" required />
                <x-campo nome="rappresentante_cf" etichetta="Il suo codice fiscale" maxlength="16" :valore="$s->rappresentante_cf" col="col-12" aiuto="Deve essere quello scritto nel certificato con cui firma." required />
                <x-scelta nome="giorni" etichetta="Scade dopo" :opzioni="\App\Models\Fsl\Collegamento::DURATE" :valore="15" col="col-12" required />
            </x-modale>
        @else<p class="mb-0">Prima scrivi la partita IVA nella <a href="{{ route('scuola-lavoro.strutture.show', $s) }}">scheda della struttura</a>: serve per riconoscere chi firma.</p>@endif
    @endif
</x-scheda>
