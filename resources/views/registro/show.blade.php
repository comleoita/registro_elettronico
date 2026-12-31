@php
    $g = $data->format('Y-m-d');
    $u = auth()->user();
    $numeri = $ore->mapWithKeys(fn ($o) => [$o->numero => $o->numero.'ª']);
    $senzaLezione = $chiusura || $data->isSunday();
    $puoFirmare = $firma && ! $data->isFuture() && ! $senzaLezione && ! $bloccato;
    $prossima = $ore->first(fn ($o) => ! isset($lezioni[$o->numero]) || ($previste[$o->numero] ?? collect())->contains(fn ($c) => $cattedre->contains($c)))?->numero;
@endphp
<x-layout :titolo="'Registro '.$classe->nome" :percorso="['Registro' => route('registro.index')]">
    <x-slot:azioni>
        @if (auth()->user()->gestione() || auth()->user()->insegnaIn($classe) || auth()->user()->coordina($classe))<a class="btn btn-outline-primary btn-sm" href="{{ route('prospetti.index', $classe) }}">Prospetti e stampe</a>@endif
        <a class="btn btn-outline-primary btn-sm" href="{{ route('registro.show', [$classe, 'data' => $data->copy()->subDay()->format('Y-m-d')]) }}">Giorno prima</a>
        <form class="d-inline"><label class="visually-hidden" for="data-reg">Giorno</label><input id="data-reg" type="date" name="data" value="{{ $g }}" class="form-control form-control-sm" data-invia></form>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('registro.show', [$classe, 'data' => $data->copy()->addDay()->format('Y-m-d')]) }}">Giorno dopo</a>
        @if ($dettagli)<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#stampa-registro">Stampa</button>@endif
    </x-slot:azioni>
    <p class="lead">{{ ucfirst($data->translatedFormat('l j F Y')) }}@unless ($data->isToday()) <a class="btn btn-link btn-sm" href="{{ route('registro.show', $classe) }}">Torna a oggi</a>@endunless</p>
    @if ($chiusura)<div class="alert alert-info">Lezioni sospese: {{ $chiusura->descrizione }}.</div>@endif

    @if ($bloccato)<div class="alert alert-info">Lo scrutinio è chiuso: lezioni, assenze e note di questo giorno non si modificano più. Può farlo solo il dirigente scolastico.</div>@endif
    @foreach ($variazioni as $v)<div class="alert alert-info">{{ $v->testo }}, per assenza dei docenti.</div>@endforeach

    {{-- Ogni riquadro sta in registro/parti: per aggiungerne uno basta un file nuovo e una riga qui sotto. --}}
    @if ($dettagli)@include('registro.parti.appello')@endif
    @include('registro.parti.lezioni')
    @if ($dettagli)
        @include('moduli.registro')
        @include('registro.parti.giustificazioni')
        <div class="row">
            <div class="col-lg-6">@include('registro.parti.agenda')</div>
            <div class="col-lg-6">@include('registro.parti.note')</div>
        </div>
    @else
        <p>Non insegni in questa classe: l'elenco degli studenti compare dopo la firma in sostituzione.</p>
    @endif

    @if ($puoFirmare)@include('registro.parti.firma')@endif
    @if ($dettagli)<x-stampa-periodo id="stampa-registro" titolo="Stampa il registro" :azione="route('registro.stampa', $classe)" :dal="$data->copy()->startOfMonth()" :al="$data" />@endif
</x-layout>
