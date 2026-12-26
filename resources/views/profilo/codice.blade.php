<x-layout titolo="Attiva il codice temporaneo">
    <x-scheda>
        @if ($obbligatorio)<p><strong>La scuola lo richiede per il tuo ruolo: completa l'attivazione per continuare.</strong></p>@endif
        <ol>
            <li class="mb-2">Installa sul telefono un'app per codici temporanei, se non ne hai già una.</li>
            <li class="mb-2">Con l'app inquadra questo riquadro, oppure scrivi la chiave a mano.</li>
            <li>Scrivi qui sotto il codice a 6 cifre che l'app ti mostra.</li>
        </ol>
        <div class="codice-qr my-3" role="img" aria-label="Codice QR con la chiave scritta sotto">{!! $qr !!}</div>
        <p>Chiave: <code class="chiave">{{ $segreto }}</code></p>
        <form method="post" action="{{ route('profilo.codice.attiva') }}">@csrf
            <div class="row"><x-campo nome="codice" etichetta="Codice a 6 cifre" required inputmode="numeric" autocomplete="one-time-code" maxlength="7" /></div>
            <button class="btn btn-primary">Attiva</button>
        </form>
    </x-scheda>
</x-layout>
