<x-layout titolo="File del sito" :percorso="['Sito web' => route('gestione-sito.index')]">
    <x-slot:azioni><button class="btn btn-primary btn-sm" type="button" data-modale="#carica-file">Carica file</button></x-slot:azioni>
    @include('sito.gestione.nav')
    <p>I file qui sono pubblici: chi ha l'indirizzo li apre. Spazio usato: {{ number_format($spazio / 1048576, 1, ',', '') }} MB. Foto e disegni sono nella pagina <a href="{{ route('gestione-sito.raccolta') }}">Immagini</a>.</p>
    <form class="row align-items-end"><x-campo nome="q" etichetta="Cerca" :valore="$q" col="col-md-4" /><x-scelta nome="cartella" etichetta="Cartella" :opzioni="$cartelle->combine($cartelle)" :valore="$cartella" vuoto="Tutte" col="col-md-4" data-invia /><div class="col-md-4 mb-5 d-flex gap-2"><button class="btn btn-primary btn-sm">Cerca</button><a class="btn btn-outline-primary btn-sm" href="{{ route('gestione-sito.file', $cestino ? [] : ['cestino' => 1]) }}">{{ $cestino ? 'Torna ai file' : 'Cestino' }}</a></div></form>
    <x-tabella :colonne="['', 'File', 'Cartella', '']" :vuoto="$cestino ? 'Il cestino è vuoto.' : 'Nessun file.'">
        @foreach ($file as $f)<tr>
            <td style="width:5rem">{{ $f->estensione }}</td>
            <td>@if ($cestino){{ $f->titolo }}@else<a href="{{ $f->indirizzo }}">{{ $f->titolo }}</a>@endif<br><span class="small text-secondary">{{ $f->nome }}, {{ $f->peso }}, {{ $f->created_at->format('d/m/Y') }}</span></td>
            <td>{{ $f->cartella }}</td>
            <td class="text-end">@if ($cestino)<x-azione :url="route('gestione-sito.file.ripristina', $f)">Ripristina</x-azione> <x-azione :url="route('gestione-sito.file.elimina', $f)" metodo="delete" conferma="Eliminare il file per sempre? Non si può annullare." classe="btn btn-outline-danger btn-xs">Elimina per sempre</x-azione>
                @else<button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modifica-file" data-dati="{{ json_encode(['azione' => route('gestione-sito.file.aggiorna', $f), 'titolo' => 'Modifica '.$f->nome, 'campi' => $f->only(['descrizione', 'cartella'])]) }}">Modifica</button> <x-azione :url="route('gestione-sito.file.elimina', $f)" metodo="delete" conferma="Spostare il file nel cestino?" classe="btn btn-outline-danger btn-xs">Elimina</x-azione>@endif</td>
        </tr>@endforeach
    </x-tabella>{{ $file->links('pagine') }}
    <datalist id="cartelle">@foreach ($cartelle as $x)<option value="{{ $x }}">@endforeach</datalist>
    <x-modale id="carica-file" titolo="Carica file" :azione="route('gestione-sito.file.carica')" salva="Carica" file><x-campo nome="file[]" etichetta="File" tipo="file" col="col-12" multiple required aiuto="Fino a 30 file, massimo 20 MB ciascuno." /><x-campo nome="descrizione" etichetta="Descrizione" col="col-12" /><x-campo nome="cartella" etichetta="Cartella" col="col-12" list="cartelle" aiuto="Scegline una o scrivi un nome nuovo." /></x-modale>
    <x-modale id="modifica-file" titolo="Modifica file" azione="#" metodo="put"><x-campo nome="descrizione" etichetta="Descrizione" col="col-12" /><x-campo nome="cartella" etichetta="Cartella" col="col-12" list="cartelle" /></x-modale>
</x-layout>
