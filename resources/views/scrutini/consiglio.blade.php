{{-- Chi siede nel Consiglio: materie, docente e, se è assente, chi lo rappresenta. --}}
@php
    $modificaConsiglio = $gestisce && ! $scrutinio->chiuso();
    $assenti = $consiglio->filter(fn ($r) => $r['presenza'] && ! $r['presenza']->presente);
    $scoperti = $assenti->filter(fn ($r) => ! $r['presenza']->sostituito_da_id);
    $daSegnare = $consiglio->filter(fn ($r) => $r['assenza'] && ($r['presenza']?->presente ?? true));
@endphp
<details class="scheda pannello" id="consiglio" @if ($modificaConsiglio || $assenti->isNotEmpty()) open @endif>
    <summary class="h5 mb-0">Docenti del Consiglio: {{ $consiglio->count() }}@if ($assenti->isNotEmpty()), {{ $assenti->count() === 1 ? '1 assente' : $assenti->count().' assenti' }}@endif</summary>
    <div class="pt-3">
        @if ($scoperti->isNotEmpty())<div class="alert alert-warning">{{ $scoperti->count() === 1 ? 'Un docente assente è' : 'Alcuni docenti assenti sono' }} senza sostituto. Lo scrutinio è valido solo se il Consiglio è completo.</div>
        @elseif ($modificaConsiglio && $daSegnare->isNotEmpty())<div class="alert alert-info">Per il giorno dello scrutinio risultano assenti: {{ $daSegnare->pluck('docente.nominativo')->join(', ') }}. Indica chi li sostituisce.</div>@endif
        <x-tabella :colonne="['Materie', 'Docente', 'Presenza', ...($modificaConsiglio ? [''] : [])]" vuoto="Nessuna cattedra assegnata.">
            @foreach ($consiglio as $r)@php($d = $r['docente']) @php($p = $r['presenza']) @php($presente = $p?->presente ?? true)
                <tr><td>{{ $r['materie'] }}</td><td>{{ $d->nominativo }}</td>
                    <td>@if ($presente) Presente @elseif ($p->sostitutoDa) Assente, lo sostituisce <strong>{{ $p->sostitutoDa->nominativo }}</strong>@else<strong class="text-danger">Assente, manca il sostituto</strong>@endif</td>
                    @if ($modificaConsiglio)<td class="text-nowrap"><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-sostituto" data-dati="{{ json_encode(['azione' => route('scrutini.consiglio', [$scrutinio, $d]), 'titolo' => 'Assente: '.$d->nominativo, 'testi' => ['stessa' => $r['stessa'] ? 'Insegnano la stessa materia: '.$r['stessa'].'.' : 'Nessun altro docente disponibile insegna la stessa materia.'], 'campi' => ['sostituito_da_id' => $p?->sostituito_da_id]]) }}">{{ $presente ? 'Segna assente' : 'Cambia sostituto' }}<span class="visually-hidden"> {{ $d->nominativo }}</span></button>
                        @unless ($presente)<x-azione :url="route('scrutini.consiglio', [$scrutinio, $d])" metodo="put" :dati="['presente' => 1]" classe="btn btn-link btn-xs">Presente</x-azione>@endunless</td>@endif</tr>
            @endforeach
        </x-tabella>
    </div>
</details>
@if ($modificaConsiglio)<x-modale id="modale-sostituto" titolo="Docente assente" :azione="route('scrutini.show', $scrutinio)" metodo="put">
    <p class="col-12">Il sostituto rappresenta il docente assente: vede il tabellone e può proporre i voti delle sue materie. Può insegnare anche un'altra materia, ma non può far già parte di questo Consiglio.</p>
    <p class="col-12" data-testo="stessa"></p>
    <x-scelta nome="sostituito_da_id" etichetta="Sostituto" :opzioni="$sostituti" vuoto="Ancora da nominare" col="col-12" />
</x-modale>@endif
