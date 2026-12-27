{{-- Libri di un elenco. $righe: adozioni; $u: chi può modificarle, se c'è. --}}
@php($u ??= null)
<link rel="stylesheet" href="{{ risorsa('css/libri.css') }}">
<ul class="libri">
    @foreach ($righe as $a)
        @php($l = $a->libro)
        <li class="libro"><x-copertina :libro="$l" />
            <div class="libro-dati"><p class="materia">{{ $a->disciplina }}@if ($a->gruppo) ({{ $a->gruppo }})@endif</p>
                <h3>{{ $l->titolo }}@if ($l->volume && $l->volume !== 'U') <span class="fw-normal">vol. {{ $l->volume }}</span>@endif</h3>
                @if ($l->sottotitolo)<p>{{ $l->sottotitolo }}</p>@endif
                <p>{{ collect([$l->autori, $l->editore])->filter()->join(', ') }}</p>
                @if ($l->isbn)<p>ISBN {{ $l->isbn }}</p>@endif
                <p class="libro-prezzo">{{ $a->prezzo === null ? 'Prezzo da indicare' : number_format($a->prezzo, 2, ',', '.').' €' }}</p>
                <div class="libro-segni">@if ($a->consigliato)<span class="badge bg-secondary">Consigliato, facoltativo</span>@elseif ($a->da_acquistare)<span class="badge bg-primary">Da acquistare</span>@else<span class="badge bg-secondary">Già in uso, non va ricomprato</span>@endif @if ($a->nuova)<span class="badge bg-success">Nuova adozione</span>@endif</div>
                @if ($u && $a->relazione)<details><summary>Motivazione</summary><p>{{ $a->relazione }}</p></details>@endif
                @if ($u && $a->elenco->modificabileDa($u, $a->materia_id))
                    <div class="libro-comandi"><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-adozione" data-dati="{{ json_encode(['azione' => route('libri.aggiorna', $a), 'titolo' => $l->titolo, 'campi' => ['materia_id' => $a->materia_id, 'gruppo' => $a->gruppo, 'nuova' => $a->nuova, 'da_acquistare' => $a->da_acquistare, 'consigliato' => $a->consigliato, 'relazione' => $a->relazione]]) }}">Modifica</button>
                    <x-azione :url="route('libri.elimina', $a)" metodo="delete" classe="btn btn-link btn-xs" conferma="Vuoi togliere questo libro dall'elenco?">Togli</x-azione></div>
                @endif
            </div></li>
    @endforeach
</ul>
