{{-- Riquadro della pagina iniziale: cosa c'è da fare, o da correggere, nella classe virtuale. --}}
@php
    $u = auth()->user();
    $servizio = app(\App\Services\ClasseVirtuale::class);
    $daCorreggere = $u->conduceCorsi() ? $servizio->daCorreggere($u) : collect();
@endphp
@if ($u->famiglia())
    @foreach ($u->alunniSeguiti()->filter(fn ($a) => $a->classe) as $a)
        @php
            $g = $servizio->daFare($a);
            $urgenti = $g['ritardo']->concat($g['settimana']);
        @endphp
        @if ($urgenti->isNotEmpty())
            <x-scheda :titolo="$u->alunno ? 'Da fare' : 'Da fare per '.$a->nome">
                <ul class="corso-righe">@foreach ($urgenti->take(4) as $e)@include('corsi.riga', ['e' => $e, 'conCorso' => true, 'alunno' => $a])@endforeach</ul>
                <a href="{{ route('corsi.da-fare', $u->alunno ? [] : ['alunno' => $a->id]) }}">{{ $urgenti->count() > 4 ? 'Vedi tutti e '.$urgenti->count() : 'Vedi tutto' }}</a>
            </x-scheda>
        @endif
    @endforeach
@elseif ($daCorreggere->isNotEmpty())
    <x-scheda titolo="Da correggere">
        <ul class="corso-righe">@foreach ($daCorreggere->take(4) as $e)@include('corsi.riga', ['e' => $e, 'conCorso' => true])@endforeach</ul>
        <a href="{{ route('corsi.da-correggere') }}">Tutti i lavori da correggere</a>
    </x-scheda>
@endif
