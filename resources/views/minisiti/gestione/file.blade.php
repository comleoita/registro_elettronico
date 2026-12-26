<x-layout :titolo="'File di '.$m->nome" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    <x-slot:azioni><button class="btn btn-primary btn-sm" type="button" data-modale="#carica-file">Carica file</button></x-slot:azioni>
    @include('minisiti.gestione.nav')
    <p>Carica qui i documenti da collegare nelle pagine, con il pulsante del collegamento dell'editor. Un file diventa pubblico solo quando compare in qualcosa che è in linea.</p>
    <form class="cerca-immagini" role="search"><label class="visually-hidden" for="q-file">Nome</label><input class="form-control" type="search" id="q-file" name="q" value="{{ $q }}" placeholder="Nome"><button class="btn btn-primary btn-sm">Cerca</button></form>
    <x-tabella :colonne="['File', '']" vuoto="Nessun file.">@foreach ($file as $f)<tr><td><a href="{{ $f->indirizzo }}">{{ $f->titolo }}</a><br><span class="small text-secondary">{{ $f->nome }}, {{ $f->peso }}, {{ $f->created_at->format('d/m/Y') }}</span></td>
        <td class="text-end"><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modifica-file" data-dati="{{ json_encode(['azione' => route('gestione-minisiti.file.aggiorna', [$m, $f]), 'campi' => ['etichetta' => $f->etichetta]]) }}">Rinomina</button> @if ($elimina($f))<x-azione :url="route('gestione-minisiti.file.elimina', [$m, $f])" metodo="delete" conferma="Eliminare il file? Non si può annullare." classe="btn btn-outline-danger btn-xs">Elimina</x-azione>@endif</td></tr>@endforeach</x-tabella>
    {{ $file->links('pagine') }}
    <x-modale id="carica-file" titolo="Carica file" :azione="route('gestione-minisiti.file', $m)" salva="Carica" file><x-campo nome="file[]" etichetta="File" tipo="file" col="col-12" multiple required aiuto="Fino a 20 file, massimo 20 MB ciascuno. Preferisci PDF accessibili." /></x-modale>
    <x-modale id="modifica-file" titolo="Rinomina file" azione="#" metodo="put"><x-campo nome="etichetta" etichetta="Nome" col="col-12" maxlength="200" /></x-modale>
</x-layout>
