@use('App\Models\Scioperi\Presenza')
@use('App\Models\Scioperi\Risposta')
@if ($s->nominativi_eliminati_il)<x-scheda><p class="mb-0">I nominativi sono stati eliminati il {{ $s->nominativi_eliminati_il->format('d/m/Y') }}. Restano i numeri in "Dati finali".</p></x-scheda>
@else
@php
    $segna = $s->attivo() && ! $s->data->isFuture();
    $stati = Presenza::STATI + ['verificare' => 'Da verificare', 'libero' => 'Giorno libero'];
    $classi = ['presente' => 'stato-accolta', 'sciopero' => 'stato-respinta', 'verificare' => 'stato-inviata'];
@endphp
<x-scheda titolo="Personale">
    <p>Dati riservati: li vedono solo il dirigente e chi ha da lui l'incarico per gli scioperi. Chi firma almeno un'ora nel registro quel giorno risulta presente. Chi non firma e non ha detto nulla resta "da verificare": il registro non lo segna mai in sciopero da solo.</p>
    @if ($s->attivo() && $s->data->isFuture())<div class="alert alert-info">Le presenze si segnano dal giorno dello sciopero.</div>@endif
    <form method="post" action="{{ route('scioperi.presenze', $s) }}">@csrf
        @foreach ($persone->groupBy(fn ($p) => ($p->stato === 'verificare' ? 'a' : 'b').'|'.$p->gruppo)->sortKeysDesc()->sortBy(fn ($r, $k) => $k[0]) as $chiave => $righe)
            @php([$dubbi, $g] = [$chiave[0] === 'a', substr($chiave, 2)])
            <fieldset data-gruppo-caselle class="mb-4"><legend class="h6">{{ ($g === 'docenti' ? 'Docenti' : 'Personale ATA').($segna ? ($dubbi ? ' da verificare' : ' già definiti') : ($dubbi ? '' : ' con situazione già nota')) }} ({{ $righe->count() }})</legend>
            @if ($segna && $dubbi)<p><button type="button" class="btn btn-outline-primary btn-xs" data-tutti>Seleziona tutti</button></p>@endif
            <x-tabella :colonne="[...($segna ? [''] : []), 'Nome', $g === 'docenti' ? 'Ore' : 'Ruolo', 'Risposta', 'Situazione']">
                @foreach ($righe as $p)<tr>@if ($segna)<td><input type="checkbox" class="form-check-input position-static" name="persone[]" value="{{ $p->chiave }}" aria-label="{{ $p->nome }}"></td>@endif
                    <td>{{ $p->nome }}@if ($p->classi->isNotEmpty())<br><small class="text-secondary">{{ $p->classi->join(', ') }}</small>@endif</td><td>{{ $g === 'docenti' ? ($p->ore->map(fn ($o) => $o.'ª')->join(', ') ?: '-') : $p->ruolo }}</td>
                    <td>{{ $p->scelta ? Risposta::SCELTE[$p->scelta] : 'Nessuna' }}</td><td>@if ($p->stato === 'verificare' && ! $segna && ! $p->nota)-@else<span class="stato {{ $classi[$p->stato] ?? '' }}">{{ $stati[$p->stato] }}</span>@endif @if ($p->a_mano)<small>segnato a mano</small>@endif @if ($p->nota)<br><small>{{ $p->nota }}</small>@endif</td></tr>@endforeach
            </x-tabella></fieldset>
        @endforeach
        @if ($segna)<div class="d-flex flex-wrap gap-2 align-items-center"><strong>Segna le persone scelte:</strong>@foreach (Presenza::STATI as $k => $n)<button class="btn btn-outline-primary btn-sm" name="stato" value="{{ $k }}">{{ $n }}</button>@endforeach<button class="btn btn-link btn-sm" name="stato" value="togli">Togli il segno</button></div>
            @if (modulo('sostituzioni') && $s->riguardaDocenti())<p class="mt-3 mb-0">Le ore dei docenti segnati in sciopero compaiono fra quelle da coprire, senza dire il motivo.@can('dirigenza') <a href="{{ route('sostituzioni.index', ['data' => $s->data->format('Y-m-d')]) }}">Apri le sostituzioni</a>@endcan</p>@endif @endif
    </form>
</x-scheda>
@endif
