{{-- Risposte di un tentativo. $corrette: mostra le soluzioni; $modifica: il docente può cambiare i punti. --}}
@php
    $cifre = \App\Services\CorrezioneQuiz::cifre(...);
@endphp
<ol class="risposte">
    @foreach ($quiz->domande($tentativo) as $d)
        @php
            $r = $tentativo->risposte[$d->id] ?? null;
            $p = $tentativo->punteggi[$d->id] ?? null;
            $data = $quiz->leggibile($d, $r);
        @endphp
        <li @class(['giusta' => $p !== null && $p >= $d->punti, 'sbagliata' => $p !== null && $p <= 0, 'parziale' => $p !== null && $p > 0 && $p < $d->punti])>
            <div class="testo-formattato">{!! $d->testo !!}</div>
            <p class="testo-libero mb-1"><small>Risposta</small> {{ $data === '' ? 'Nessuna' : $data }}</p>
            @if ($corrette && ! ($p !== null && $p >= $d->punti) && $quiz->soluzione($d) !== '')<p class="mb-1"><small>Giusta</small> {{ $quiz->soluzione($d) }}</p>@endif
            @if ($corrette && $d->spiegazione)<p class="testo-libero mb-1"><small>Spiegazione</small> {{ $d->spiegazione }}</p>@endif
            @if ($modifica)<label class="risposta-punti">Punti <input type="number" name="punti[{{ $d->id }}]" value="{{ $p }}" min="0" max="{{ $d->punti }}" step="0.25" class="form-control" form="valuta"> su {{ $cifre($d->punti) }}@if ($p === null) <span class="stato corso-stato-consegnata">Da leggere</span>@endif</label>
            @else<small>{{ $p === null ? 'In attesa del docente' : $cifre($p).' su '.$cifre($d->punti) }}</small>@endif
        </li>
    @endforeach
</ol>
