@php($gruppi = $e->collegi->groupBy('componente'))
<x-pdf :titolo="$e->titolo">@include('pdf.elezioni.stile')
@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $e, 'tipi' => 'manifesto_elezione'])
@if (! $e->manifesto_il)<p class="c no">BOZZA</p>@endif
<h1>Elezioni</h1><p class="sotto">{{ $e->titolo }} - Anno scolastico {{ $e->annoScolastico->nome }}</p>
<div class="quando">Si vota {{ $e->periodo }}<br><small>{{ config('elezioni.modi.'.$e->modo_voto.'.luogo') }}</small></div>
<div class="testo">{!! $testo !!}</div>
@if ($e->tipo === 'classe')
    <table class="blocco"><tr><td class="fascia" colspan="{{ $gruppi->count() }}">Chi si elegge</td></tr><tr>@foreach ($gruppi as $componente => $suoi)<td class="colonna" style="width:{{ 100 / $gruppi->count() }}%"><b class="t">{{ mb_strtoupper(config("elezioni.componenti.$componente")) }}</b><br>
        @foreach ($suoi->groupBy('seggi') as $n => $classi){{ $n === 1 ? 'Un rappresentante' : "$n rappresentanti" }} in ogni classe{{ $suoi->groupBy('seggi')->count() > 1 ? ': '.$classi->map(fn ($c) => $c->classe->nome)->join(', ') : '' }}<br>@endforeach</td>@endforeach</tr>
        <tr><td class="colonna" colspan="{{ $gruppi->count() }}"><b class="t">CLASSI</b><br>{{ $e->collegi->unique('classe_id')->map(fn ($c) => $c->classe->nome)->join(', ') }}</td></tr></table>
@else
    @foreach ($e->collegi as $c)
        @php($liste = $c->liste->where('stato', 'ammessa'))
        @php($singoli = $c->candidati->where('stato', 'ammessa')->whereNull('lista_id'))
        @php($senza = $c->senzaVoto())
        @forelse ($liste->chunk(2) as $coppia)<table class="blocco">@if ($loop->first)@include('pdf.elezioni.fascia')@endif<tr>@foreach ($coppia as $l)<td class="colonna" @if ($coppia->count() === 1) colspan="2" @else style="width:50%" @endif><b>Lista {{ $l->romano }}</b><br><i>&laquo;{{ $l->motto }}&raquo;</i><br>@foreach ($l->candidati->where('stato', 'ammessa') as $x){{ $loop->iteration }}. {{ $x->nome }}<br>@endforeach</td>@endforeach</tr></table>
        @empty<table class="blocco">@include('pdf.elezioni.fascia')<tr><td class="colonna" colspan="2">@forelse ($singoli as $x){{ $x->nome }}<br>@empty<span class="vuoto">{{ $senza === 'diritto' ? 'Gli elettori non superano i posti: ne fanno parte tutti, senza votazione.' : ($senza ? 'Gli elettori sono uno in più dei posti: si procede per sorteggio.' : ($e->manifesto_il ? 'Nessuna candidatura ammessa.' : 'Candidature ancora da convalidare.')) }}</span>@endforelse</td></tr></table>@endforelse
    @endforeach
@endif
@include('pdf.elezioni.firma', ['quando' => $e->manifesto_il ?? $e->indetta_il])</x-pdf>
