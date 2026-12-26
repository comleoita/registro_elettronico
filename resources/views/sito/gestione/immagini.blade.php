<x-layout titolo="Immagini del sito" :percorso="['Sito web' => route('gestione-sito.index')]">
    <x-slot:azioni><button class="btn btn-primary btn-sm" type="button" data-modale="#carica-immagini">Carica immagini</button></x-slot:azioni>
    @include('sito.gestione.nav')
    <p>Le immagini qui sono pubbliche: chi ha l'indirizzo le apre. Quelle inserite in circolari, verbali e altri documenti restano riservate e non compaiono in questa pagina.</p>
    <form class="cerca-immagini" role="search"><label class="visually-hidden" for="q-immagini">Nome o parola chiave</label><input class="form-control" type="search" id="q-immagini" name="q" value="{{ $q }}" placeholder="Nome o parola chiave">@if ($cestino)<input type="hidden" name="cestino" value="1">@endif<button class="btn btn-primary btn-sm">Cerca</button><a class="btn btn-outline-primary btn-sm" href="{{ route('gestione-sito.raccolta', $cestino ? [] : ['cestino' => 1]) }}">{{ $cestino ? 'Torna alle immagini' : 'Cestino' }}</a></form>
    <x-quadratini :immagini="$immagini" :vuoto="$cestino ? 'Il cestino è vuoto.' : ($q !== '' ? 'Nessuna immagine trovata.' : 'Nessuna immagine: carica la prima.')">
        @foreach ($immagini as $f)<li>
            @if ($cestino)<span class="figura-assente">{{ $f->estensione }}</span>@else<a href="{{ $f->indirizzo }}"><img src="{{ $f->miniatura }}" alt="{{ $f->descrizione ?: $f->titolo }}" loading="lazy"></a>@endif
            <strong>{{ $f->titolo }}</strong>
            <span class="parole">{{ $f->parole }}</span>
            @if (! $cestino && ! $f->descrizione)<span class="manca">Manca il testo alternativo</span>@endif
            <div class="comandi">@if ($cestino)<x-azione :url="route('gestione-sito.file.ripristina', $f)">Ripristina</x-azione> <x-azione :url="route('gestione-sito.file.elimina', $f)" metodo="delete" conferma="Eliminare l'immagine per sempre? Non si può annullare." classe="btn btn-outline-danger btn-xs">Elimina per sempre</x-azione>
                @else<button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modifica-immagine" data-dati="{{ json_encode(['azione' => route('gestione-sito.raccolta.aggiorna', $f), 'campi' => ['etichetta' => $f->etichetta, 'descrizione' => $f->descrizione, 'parole' => $f->parole]]) }}">Modifica</button> <x-azione :url="route('gestione-sito.file.elimina', $f)" metodo="delete" conferma="Spostare l'immagine nel cestino?" classe="btn btn-outline-danger btn-xs">Elimina</x-azione>@endif</div>
        </li>@endforeach
    </x-quadratini>
    {{ $immagini->links('pagine') }}
    @include('minisiti.gestione.moduli-immagini', ['carica' => route('gestione-sito.raccolta.carica')])
</x-layout>
