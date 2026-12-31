@php
    $g = $q->data->format('Y-m-d');
    $vai = fn ($x) => route('sostituzioni.giorno', ['data' => $x->format('Y-m-d')]);
@endphp
<x-layout titolo="Sostituzioni del giorno">
    @if ($righe->isNotEmpty() || $q->variazioni->isNotEmpty())<x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('sostituzioni.giorno.pdf', ['data' => $g]) }}">Scarica il PDF (A4)</a></x-slot:azioni> @endif
    <div class="giorno-scelto">
        @if ($q->data->gt(today()))<a class="btn btn-outline-primary btn-sm" href="{{ $vai($q->data->copy()->subDay()) }}" aria-label="Giorno precedente">‹</a>@endif
        <form><label class="visually-hidden" for="giorno">Giorno</label><input class="form-control" type="date" id="giorno" name="data" value="{{ $g }}" min="{{ today()->format('Y-m-d') }}" max="{{ $ultimo->format('Y-m-d') }}" data-invia></form>
        @if ($q->data->lt($ultimo))<a class="btn btn-outline-primary btn-sm" href="{{ $vai($q->data->copy()->addDay()) }}" aria-label="Giorno successivo">›</a>@endif
        <strong>{{ ucfirst($q->data->translatedFormat('l j F Y')) }}</strong></div>
    @if ($q->chiusura)<div class="alert alert-warning">{{ $q->chiusura }}</div>
    @elseif ($q->sciopero)<div class="alert alert-warning">In un giorno di sciopero dei docenti le sostituzioni non si pubblicano qui.</div>
    @else
        <x-scheda titolo="Chi sostituisce"><x-tabella :colonne="['Ora', 'Classe', 'Aula o laboratorio', 'Docente che sostituisce']" vuoto="Nessuna sostituzione.">
            @foreach ($righe as $r)<tr><td>{{ $r->ora }}ª @if ($o = $ore->get($r->ora))<small>{{ $o->inizio }}-{{ $o->fine }}</small>@endif</td><td><strong>{{ $r->nome }}</strong></td><td>{{ $r->locale ?? '-' }}</td><td>{{ $r->supplenza->supplente->nominativo }}</td></tr>@endforeach
        </x-tabella></x-scheda>
        @if ($q->variazioni->isNotEmpty())<x-scheda titolo="Entrate posticipate e uscite anticipate"><x-tabella :colonne="['Classe', 'Variazione']">
            @foreach ($q->variazioni as $v)<tr><td><strong>{{ $v->classe->nome }}</strong></td><td>{{ $v->testo }}</td></tr>@endforeach
        </x-tabella></x-scheda>@endif
        <p class="small text-secondary">Può cambiare durante la giornata.</p>
    @endif
</x-layout>
