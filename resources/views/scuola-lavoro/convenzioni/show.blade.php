@php($stato = $c->stato)
@php($s = $c->struttura)
<x-layout :titolo="'Convenzione '.$c->codice" :percorso="['Strutture e convenzioni' => route('scuola-lavoro.strutture.index'), $s->nome => route('scuola-lavoro.strutture.show', $s)]">
    <x-slot:azioni>@if ($c->testo)<a class="btn {{ $stato === 'da_firmare' ? 'btn-primary' : 'btn-outline-primary' }} btn-sm" href="{{ route('scuola-lavoro.convenzioni.pdf', $c) }}">{{ $stato === 'da_firmare' ? 'Stampa' : 'PDF del testo' }}</a>@endif
        @if ($stato === 'bozza')<x-azione :url="route('scuola-lavoro.convenzioni.prepara', $c)" conferma="Il testo salvato non si potrà più modificare. Preparare la convenzione per la firma?" classe="btn btn-primary btn-sm">Prepara per la firma</x-azione>@endif
        @if (! in_array($stato, ['bozza', 'chiusa'], true))<button type="button" class="btn {{ $stato === 'da_firmare' ? 'btn-primary' : 'btn-outline-primary' }} btn-sm" data-modale="#carica">Carica un file</button>@endif </x-slot:azioni>
    <p>{{ $s->nome }}, dal {{ $c->dal->format('d/m/Y') }} al {{ $c->al->format('d/m/Y') }}. @include('scuola-lavoro.convenzioni.stato')</p>
    <x-protocollo :di="$c" :tipi="$c->firmata ? ['convenzione_fsl'] : []" />
    <ol class="fsl-passi">@foreach (['Testo' => $stato !== 'bozza', 'Firma' => $c->firmata !== null, 'Originale conservato' => (bool) ($c->firmata?->conforme_il || $c->firmata?->firma === 'digitale'), 'Valutazione dei rischi' => $c->documenti->contains(fn ($d) => $d->tipo === 'rischi' && ! $d->sostituito_il)] as $passo => $fatto)<li @class(['fatto' => $fatto])><span aria-hidden="true">{{ $fatto ? '✓' : $loop->iteration }}</span> {{ $passo }}<span class="visually-hidden">{{ $fatto ? ': fatto' : ': da fare' }}</span></li>@endforeach</ol>
    @if ($stato === 'bozza')
        <form method="post" action="{{ route('scuola-lavoro.convenzioni.update', $c) }}">@csrf @method('put')<x-scheda titolo="Testo"><div class="row"><x-campo nome="dal" etichetta="Dal" tipo="date" :valore="$c->dal" col="col-md-4" required /><x-campo nome="al" etichetta="Al" tipo="date" :valore="$c->al" col="col-md-4" required />
            <x-area nome="testo" etichetta="Testo della convenzione" :valore="$c->testo" righe="22" data-editor="completo" required /><x-spunta nome="ricomponi" etichetta="Riscrivi il testo dal modello con i dati attuali (perdi le modifiche)" col="col-12" /><x-modello tipo="convenzione_fsl" etichetta="Modello da usare se riscrivi il testo" /></div><button class="btn btn-primary mt-3">Salva la bozza</button></x-scheda></form>
    @elseif ($stato === 'da_firmare')
        @if ($online && $c->testo)@include('scuola-lavoro.convenzioni.online')@endif
        <x-scheda :titolo="$online && $c->testo ? 'Oppure senza collegamento' : 'Come si firma'">@if ($c->testo)
            <ol class="mb-0">@if ($s->soloDigitale())<li>Scarica il PDF e fallo firmare digitalmente dal dirigente e dalla struttura, fuori dal registro.</li><li>Carica qui il file firmato, PDF o .p7m: con una pubblica amministrazione la firma su carta non è valida.</li>
                @else<li>Stampa il PDF: ogni pagina porta il codice {{ $c->codice }}.</li><li>Fallo firmare dal dirigente e dal legale rappresentante della struttura.</li><li>Carica la scansione e indica dove conservi l'originale. In alternativa carica il file firmato digitalmente fuori dal registro.</li>@endif</ol>
            <x-azione :url="route('scuola-lavoro.convenzioni.bozza', $c)" conferma="Le copie già stampate non varranno più. Tornare alla bozza?" classe="btn btn-link btn-sm px-0 mt-2">Correggi il testo</x-azione>@else<p class="mb-0">Carica la copia della convenzione già firmata.</p>@endif</x-scheda>
    @endif
    @if ($stato === 'chiusa')<div class="alert alert-info">Chiusa il {{ $c->chiusa_il->format('d/m/Y') }}: {{ $c->motivo }}</div>@endif
    <x-scheda titolo="Documenti">@include('scuola-lavoro.file', ['documenti' => $c->documenti])
        <p class="small text-secondary mb-0">I file sono cifrati e si aprono solo se corrispondono ancora all'impronta. Il registro controlla le firme solo quando l'azienda firma online; per gli altri file usa un programma di verifica riconosciuto.</p></x-scheda>
    <div class="d-flex flex-wrap gap-2">@if ($c->firmata || $stato === 'chiusa')@if ($stato === 'chiusa')<x-azione :url="route('scuola-lavoro.convenzioni.chiudi', $c)" classe="btn btn-outline-primary btn-sm">Riapri</x-azione>@else<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#chiudi">Chiudi in anticipo</button>@endif @endif
        @if ($c->documenti->isEmpty() && ! $percorsi)<x-azione :url="route('scuola-lavoro.convenzioni.destroy', $c)" metodo="delete" conferma="Eliminare la convenzione?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione>@endif</div>
    @include('scuola-lavoro.carica', ['azione' => route('scuola-lavoro.convenzioni.documenti', $c), 'digitale' => $s->soloDigitale(), 'tipi' => ['firmato' => 'Convenzione firmata', 'rischi' => 'Valutazione dei rischi per gli studenti', 'altro' => 'Altro documento']])
    <x-modale id="chiudi" titolo="Chiudi la convenzione" :azione="route('scuola-lavoro.convenzioni.chiudi', $c)" salva="Chiudi"><x-campo nome="motivo" etichetta="Motivo" maxlength="200" col="col-12" aiuto="Per esempio: recesso comunicato il 10/12." required /></x-modale>
</x-layout>
