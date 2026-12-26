<x-layout :titolo="'Immagini di '.$m->nome" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    <x-slot:azioni><button class="btn btn-primary btn-sm" type="button" data-modale="#carica-immagini">Carica immagini</button></x-slot:azioni>
    @include('minisiti.gestione.nav')
    <p>Un'immagine diventa pubblica solo quando compare in qualcosa che è in linea.</p>
    <form class="cerca-immagini" role="search"><label class="visually-hidden" for="q-immagini">Nome o parola chiave</label><input class="form-control" type="search" id="q-immagini" name="q" value="{{ $q }}" placeholder="Nome o parola chiave"><button class="btn btn-primary btn-sm">Cerca</button></form>
    <x-quadratini :immagini="$file" :vuoto="$q !== '' ? 'Nessuna immagine trovata.' : 'Nessuna immagine: carica la prima.'">
        @foreach ($file as $f)<li>
            <a href="{{ $f->indirizzo }}"><img src="{{ $f->miniatura }}" alt="{{ $f->descrizione ?: $f->titolo }}" loading="lazy"></a><strong>{{ $f->titolo }}</strong><span class="parole">{{ $f->parole }}</span>
            @if (! $f->descrizione)<span class="manca">Manca il testo alternativo</span>@endif
            <div class="comandi"><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modifica-immagine" data-dati="{{ json_encode(['azione' => route('gestione-minisiti.file.aggiorna', [$m, $f]), 'campi' => ['etichetta' => $f->etichetta, 'descrizione' => $f->descrizione, 'parole' => $f->parole]]) }}">Modifica</button> @if ($elimina($f))<x-azione :url="route('gestione-minisiti.file.elimina', [$m, $f])" metodo="delete" conferma="Eliminare l'immagine? Non si può annullare." classe="btn btn-outline-danger btn-xs">Elimina</x-azione>@endif</div>
        </li>@endforeach
    </x-quadratini>
    {{ $file->links('pagine') }}
    @include('minisiti.gestione.moduli-immagini', ['carica' => route('gestione-minisiti.immagini', $m)])
</x-layout>
