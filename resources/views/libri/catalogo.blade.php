@use('App\Models\Libro')
@php($u = auth()->user())
<x-layout titolo="Catalogo dei libri" :percorso="['Libri di testo' => route('libri.index')]">
    <x-slot:azioni>@if ($mancanti)<x-azione :url="route('libri.copertine')" classe="btn btn-outline-primary btn-sm">Cerca le copertine mancanti ({{ $mancanti }})</x-azione>@endif</x-slot:azioni>
    <link rel="stylesheet" href="{{ risorsa('css/libri.css') }}">
    <form class="row align-items-end"><x-campo nome="q" etichetta="Titolo, autore, editore o ISBN" :valore="request('q')" col="col-md-6" /><x-scelta nome="incompleti" etichetta="Mostra" :opzioni="['0' => 'Tutti', '1' => 'Senza prezzo o versione']" :valore="(int) request()->boolean('incompleti')" col="col-md-4" data-invia /></form>
    @if ($libri->isEmpty())<p>Nessun libro.</p>@endif
    <ul class="libri mb-4">@foreach ($libri as $l)
        <li class="libro"><x-copertina :libro="$l" /><div class="libro-dati"><h2 class="h6">{{ $l->titolo }}@if ($l->volume && $l->volume !== 'U') <span class="fw-normal">vol. {{ $l->volume }}</span>@endif</h2><p>{{ collect([$l->autori, $l->editore])->filter()->join(', ') }}</p>@if ($l->isbn)<p>ISBN {{ $l->isbn }}</p>@endif
            <p class="libro-prezzo">{{ $l->prezzo === null ? 'Prezzo da indicare' : number_format($l->prezzo, 2, ',', '.').' €' }}</p><p><small>{{ Libro::VERSIONI[$l->versione] ?? 'Versione da indicare' }}. {{ $l->adozioni_count === 1 ? 'In un elenco' : "In {$l->adozioni_count} elenchi" }}.</small></p>
            @if ($l->modificabileDa($u))<div class="libro-comandi"><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-libro" data-dati="{{ json_encode(['azione' => route('libri.libro', $l), 'titolo' => $l->titolo, 'campi' => $l->only(['titolo', 'volume', 'isbn', 'prezzo', 'autori', 'editore', 'sottotitolo', 'versione']) + ['togli' => false]]) }}">Modifica</button>
                @if ($u->gestione() && ! $l->adozioni_count) <x-azione :url="route('libri.libro.elimina', $l)" metodo="delete" classe="btn btn-link btn-xs" conferma="Vuoi eliminare questo libro dal catalogo?">Elimina</x-azione>@endif</div>@endif</div></li>
    @endforeach</ul>{{ $libri->links('pagine') }}
    <x-modale id="modale-libro" titolo="Modifica" azione="" metodo="put" larga file>@include('libri.campi')<x-campo nome="immagine" etichetta="Copertina" tipo="file" accept="image/jpeg,image/png,image/webp,image/gif" aiuto="JPG, PNG, WebP o GIF, fino a 10 MB." /><x-spunta nome="togli" etichetta="Togli la copertina attuale" /></x-modale>
</x-layout>
