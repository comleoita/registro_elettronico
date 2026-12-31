<x-layout :titolo="$m ? 'Importa da un altro sito' : 'Importa il vecchio sito'" :percorso="$m ? ['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)] : ['Sito web' => route('gestione-sito.index')]">
    @include($m ? 'minisiti.gestione.nav' : 'sito.gestione.nav')
    <p class="lead">@if ($m)Copia articoli, pagine, immagini e documenti da un altro sito. Tutto resta solo in «{{ $m->nome }}».@else Copia notizie, pagine, immagini e documenti dal sito che la scuola usa adesso.@endif</p>
    <x-scheda titolo="Da dove copiare"><form method="post" action="{{ $rotta('crea') }}">@csrf
        <div class="row">
            <x-campo nome="indirizzo" etichetta="Indirizzo del sito" :aiuto="'Per esempio '.($m ? 'giornalino.altervista.org' : 'www.scuola.edu.it')" maxlength="300" inputmode="url" required />
            <x-scelta nome="fonte" etichetta="Realizzato con" :opzioni="$fonti" vuoto="Riconoscilo da solo" />
            <x-spunta nome="titolare" etichetta="Il sito e i suoi contenuti sono della nostra scuola" col="col-12" required />
        </div>
        <p class="small text-secondary">Il registro legge solo le pagine pubbliche: l'altro sito non cambia. Prima di copiare vedrai che cosa ha trovato.</p>
        <button class="btn btn-primary">Cerca i contenuti</button>
    </form></x-scheda>
    @if ($importazioni->isNotEmpty())
        <x-scheda titolo="Importazioni"><x-tabella :colonne="['Sito', 'Stato', 'Copiati', 'Avviata']">
            @foreach ($importazioni as $i)<tr><td><a href="{{ $rotta('mostra', $i) }}">{{ $i->host }}</a><br><small class="text-secondary">{{ $fonti[$i->fonte] ?? $i->fonte }}</small></td><td>{{ $i::STATI[$i->stato] }}</td><td>{{ $i->copiate_count }}</td><td>{{ $i->created_at->format('d/m/Y') }}@if ($i->autore)<br><small class="text-secondary">{{ $i->autore->name }}</small>@endif</td></tr>@endforeach
        </x-tabella></x-scheda>
    @endif
</x-layout>
