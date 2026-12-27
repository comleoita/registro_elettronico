<x-layout titolo="Importa il vecchio sito" :percorso="['Sito web' => route('gestione-sito.index')]">
    @include('sito.gestione.nav')
    <p class="lead">Copia notizie, pagine, immagini e documenti dal sito che la scuola usa adesso.</p>
    <x-scheda titolo="Da dove copiare"><form method="post" action="{{ route('gestione-sito.trasferimento.crea') }}">@csrf
        <div class="row">
            <x-campo nome="indirizzo" etichetta="Indirizzo del sito" aiuto="Per esempio www.scuola.edu.it" maxlength="300" inputmode="url" required />
            <x-scelta nome="fonte" etichetta="Realizzato con" :opzioni="$fonti" vuoto="Riconoscilo da solo" />
            <x-spunta nome="titolare" etichetta="Il sito e i suoi contenuti sono della nostra scuola" col="col-12" required />
        </div>
        <p class="small text-secondary">Il registro legge solo le pagine pubbliche: il vecchio sito non cambia. Prima di copiare vedrai che cosa ha trovato.</p>
        <button class="btn btn-primary">Cerca i contenuti</button>
    </form></x-scheda>
    @if ($importazioni->isNotEmpty())
        <x-scheda titolo="Importazioni"><x-tabella :colonne="['Sito', 'Stato', 'Copiati', 'Avviata']">
            @foreach ($importazioni as $i)<tr><td><a href="{{ route('gestione-sito.trasferimento.mostra', $i) }}">{{ $i->host }}</a><br><small class="text-secondary">{{ $fonti[$i->fonte] ?? $i->fonte }}</small></td><td>{{ $i::STATI[$i->stato] }}</td><td>{{ $i->copiate_count }}</td><td>{{ $i->created_at->format('d/m/Y') }}@if ($i->autore)<br><small class="text-secondary">{{ $i->autore->name }}</small>@endif</td></tr>@endforeach
        </x-tabella></x-scheda>
    @endif
</x-layout>
