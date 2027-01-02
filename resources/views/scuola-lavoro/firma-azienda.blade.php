{{-- Pagina del legale rappresentante, senza account. $passo: chiuso, dati, firma, fatto --}}
<x-layout titolo="Firma della convenzione">
    <div class="row justify-content-center"><div class="col-lg-8">
    @if ($passo === 'chiuso')
        <x-scheda><p class="lead">Questo collegamento non è valido.</p><p class="mb-0">Può essere scaduto, annullato o bloccato. Chiedi alla scuola di mandartene uno nuovo.</p></x-scheda>
    @elseif ($passo === 'fatto')
        <x-scheda><p class="lead">La convenzione è stata firmata.</p><p class="mb-0">@if ($l)Abbiamo ricevuto il file di {{ $l->rappresentante }} il {{ $l->firmato_il->format('d/m/Y \a\l\l\e H:i') }} e la firma è valida. @endif Ora firma il dirigente scolastico: la scuola ti manderà la copia completa. Puoi chiudere la pagina.</p></x-scheda>
    @elseif ($passo === 'dati')
        <x-scheda titolo="Conferma i tuoi dati">
            <p>Questa pagina è per il legale rappresentante della struttura che ospita gli studenti.</p>
            <form method="post" action="{{ url()->current() }}">@csrf
                <div class="row"><x-campo nome="partita_iva" etichetta="Partita IVA o codice fiscale della struttura" maxlength="20" col="col-12" autocomplete="off" required />
                    <x-campo nome="codice_fiscale" etichetta="Codice fiscale di chi firma" maxlength="20" col="col-12" autocomplete="off" autocapitalize="characters" spellcheck="false" required /></div>
                <button class="btn btn-primary">Continua</button>
            </form>
        </x-scheda>
    @else
        @php($token = request()->route('token'))
        <p>Convenzione <strong>{{ $c->codice }}</strong> fra {{ impostazione('istituto_nome', 'la scuola') }} e {{ $c->struttura->nome }}, dal {{ $c->dal->format('d/m/Y') }} al {{ $c->al->format('d/m/Y') }}. Firma {{ $l->rappresentante }}.</p>
        <x-scheda titolo="1. Scarica e leggi">
            <div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" href="{{ route('convenzione.firma.pdf', $token) }}" download>Scarica il PDF</a>
                <button type="button" class="btn btn-outline-primary" data-condividi="{{ route('convenzione.firma.pdf', $token) }}" data-nome="{{ $c->codice }}.pdf" hidden>Apri in un'altra app</button></div>
            <p class="small text-secondary mt-3 mb-0" data-aiuto-condividi hidden>Con "Apri in un'altra app" puoi passare il PDF direttamente a CIE Sign.</p>
        </x-scheda>
        <x-scheda titolo="2. Firma il file">
            <h3 class="h6">Firme elettroniche accettate:</h3>
            <ul class="firme-accettate list-unstyled mb-3">
                @foreach ([
                    'cie' => ['Carta d\'identità elettronica', 'Con l\'app CIE Sign, sul telefono. Scegli il formato .p7m, non PDF.'],
                    'cns' => ['CNS', 'Per esempio la Tessera Sanitaria attivata, con un lettore e un programma di firma.'],
                    'digitale' => ['Firma digitale', 'Quella aziendale o personale, con il programma del tuo gestore.'],
                ] as $tipo => [$nome, $come])
                    <li><img src="{{ asset("svg/firme/$tipo.svg") }}" alt="" width="342" height="216"><div><strong>{{ $nome }}</strong><span class="d-block small">{{ $come }}</span></div></li>
                @endforeach
            </ul>
            <p>Qualunque firma usi, deve essere quella del <strong>legale rappresentante</strong>: {{ $l->rappresentante }}.</p>
            <p class="mb-0">Anche con gli altri programmi è meglio il formato <strong>.p7m (CAdES)</strong>, che lascia intatto il documento. Un PDF modificato dal programma di firma non viene accettato. Non aprirlo e salvarlo con altri programmi.</p>
        </x-scheda>
        <x-scheda titolo="3. Carica il file firmato">
            <form method="post" action="{{ route('convenzione.firma.carica', $token) }}" enctype="multipart/form-data">@csrf
                <div class="row"><x-campo nome="file" etichetta="File firmato" tipo="file" col="col-12" aiuto="File .p7m o PDF firmato, al massimo 10 MB." required /></div>
                <button class="btn btn-primary">Invia alla scuola</button>
            </form>
        </x-scheda>
        <p class="small text-secondary">Il collegamento vale fino al {{ $l->scade_il->format('d/m/Y') }}. La scuola controlla la firma, il codice fiscale e che il documento sia rimasto uguale.</p>
    @endif
    </div></div>
</x-layout>
