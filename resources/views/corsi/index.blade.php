@php
    $u = auth()->user();
    $passato = $anno && ! $anno->is(anno_corrente());
    $daFare ??= null;
    $scadenze = $daFare ? $daFare['ritardo']->concat($daFare['settimana'])->concat($daFare['dopo'])->countBy('corso_id')->all() : [];
@endphp
<x-layout :titolo="$passato ? 'Classe virtuale '.$anno->nome : 'Classe virtuale'">
    <x-slot:azioni>
        @if ($u->famiglia())
            <a class="btn btn-primary btn-sm" href="{{ route('corsi.da-fare', $u->alunno || ! $alunno ? [] : ['alunno' => $alunno->id]) }}">Da fare</a>
        @else
            @if ($u->insegnante())
                <a class="btn btn-primary btn-sm" href="{{ route('corsi.da-correggere') }}">Da correggere</a>
                <a class="btn btn-outline-primary btn-sm" href="{{ route('corsi.archivio') }}">Domande</a>
                <a class="btn btn-outline-primary btn-sm" href="{{ route('corsi.griglie') }}">Griglie</a>
            @endif
            @if (! $passato)<a class="btn btn-outline-primary btn-sm" href="{{ route('corsi.crea') }}">Nuovo corso</a>@endif
        @endif
    </x-slot:azioni>
    @include('corsi.figli')
    @if ($classi ?? null)@if ($classi->isNotEmpty() && ! $passato)
        <form class="row"><x-scelta nome="classe" etichetta="Consulta i corsi di una classe" :opzioni="$classi->pluck('nome', 'id')" :valore="$classe?->id" vuoto="Scegli" col="col-md-4" data-invia /></form>
    @endif @endif
    @if ($corsi->isNotEmpty())@include('corsi.riquadri', ['attese' => $attese ?? []])
    @elseif ($u->famiglia())<p>Non ci sono ancora corsi: compaiono appena i docenti hanno le loro cattedre.</p>
    @elseif ($u->insegnante() || ($classe ?? null))<p>Non ci sono corsi. Quelli delle tue classi compaiono da soli quando la segreteria inserisce le cattedre.</p>@endif
    @if (($liberi ?? collect())->isNotEmpty())<h2 class="h5 mt-4">Corsi liberi</h2>@include('corsi.riquadri', ['corsi' => $liberi, 'attese' => []])@endif
    @if ($anni->isNotEmpty() || $passato)
        <p class="small mt-4">Altri anni: @if ($passato)<a class="me-2" href="{{ route('corsi.index') }}">anno in corso</a>@endif @foreach ($anni as $a)<a class="me-2" href="{{ route('corsi.index', array_filter(['anno' => $a->id, 'alunno' => request('alunno')])) }}">{{ $a->nome }}</a>@endforeach</p>
    @endif
</x-layout>
