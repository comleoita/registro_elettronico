@if ($s->stato === 'revocato')<x-scheda><p class="mb-0">Lo sciopero è stato revocato: non ci sono dati.</p></x-scheda>
@elseif ($s->data->isFuture())<x-scheda><p class="mb-0">I numeri compaiono dal giorno dello sciopero.</p></x-scheda>
@else
<x-scheda titolo="Numeri per il SIDI">
    @if ($s->attivo())<div class="alert alert-info">Sono provvisori finché non chiudi lo sciopero.</div>@endif
    <x-tabella :colonne="['Personale', 'Totale', 'In sciopero', 'Assenti per altri motivi', 'Presenti', 'Giorno libero', 'Da verificare']">
        @foreach ($totali['personale'] as $g => $n)<tr><td>{{ $g === 'docenti' ? 'Docenti' : 'ATA' }}</td><td>{{ $n['totale'] }}</td><td><strong>{{ $n['sciopero'] }}</strong></td><td>{{ $n['assente'] }}</td><td>{{ $n['presente'] }}</td><td>{{ $n['libero'] }}</td><td>{{ $n['verificare'] }}</td></tr>@endforeach
    </x-tabella>
    <x-tabella :colonne="['Strutture', 'Totale', 'Attività sospesa del tutto', 'Attività ridotta']">
        @foreach (['plessi' => 'Plessi', 'classi' => 'Classi'] as $k => $n)<tr><td>{{ $n }}</td><td>{{ $totali[$k]['totale'] }}</td><td>{{ $totali[$k]['chiuse'] }}</td><td>{{ $totali[$k]['ridotte'] }}</td></tr>@endforeach
    </x-tabella>
    <p class="small text-secondary mb-0">Vanno riportati a mano nel SIDI, in "Rilevazione scioperi web". Le classi si contano dalle ore firmate nel registro: controllale prima di trascriverle.</p>
</x-scheda>
@if ($s->attivo())
    @unless ($s->data->isFuture())<x-scheda titolo="Chiudi lo sciopero">
        <p>I numeri diventano definitivi e le presenze non si modificano più.@if ($s->assenze_alunni === 'giustificate') Le assenze degli alunni di quel giorno ancora da giustificare vengono giustificate.@endif</p>
        <form method="post" action="{{ route('scioperi.chiudi', $s) }}" class="row align-items-end" data-conferma="Chiudere lo sciopero? Dopo non si potranno più cambiare le presenze.">@csrf<x-campo nome="trattenute" etichetta="Trattenute, in euro" tipo="number" step="0.01" min="0" col="col-md-4" aiuto="Facoltativo, per la notizia sul sito." /><div class="col-md-4 mb-4"><button class="btn btn-primary btn-sm">Chiudi lo sciopero</button></div></form>
    </x-scheda>@endunless
@else
    <x-scheda titolo="Dopo la chiusura">
        @if (modulo('sito'))<p>La legge 146/1990 (art. 5) chiede di rendere pubblici numero dei partecipanti, durata e trattenute. La notizia contiene solo i totali.</p>
            <x-azione :url="route('scioperi.notizia', $s)" classe="btn btn-primary btn-sm">{{ $s->notizia_id ? 'Apri la notizia' : 'Prepara la notizia per il sito' }}</x-azione>@endif
        @if ($s->nominativi_eliminati_il)<p class="mt-3 mb-0">Nominativi eliminati il {{ $s->nominativi_eliminati_il->format('d/m/Y') }}.</p>
        @else<p class="mt-3">Quando la segreteria ha comunicato le trattenute, i nomi non servono più.</p><x-azione :url="route('scioperi.nominativi', $s)" metodo="delete" conferma="Eliminare risposte, presenze e nomi di questo sciopero? Non si possono recuperare. Restano solo i numeri." classe="btn btn-outline-danger btn-sm">Elimina i nominativi</x-azione>@endif
    </x-scheda>
@endif
@endif
