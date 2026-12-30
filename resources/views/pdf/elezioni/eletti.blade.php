@php($attivi = fn ($c) => $c->nomine->where('stato', 'in_carica'))
<x-pdf :titolo="'Eletti: '.$e->titolo">@include('pdf.elezioni.stile')
@include('pdf.testata')@include('pdf.protocollo.numero', ['di' => $e, 'tipi' => 'eletti_elezione'])
<h1>{{ $e->tipo === 'classe' ? 'Rappresentanti eletti nei consigli di classe' : 'Eletti: '.$e->organo }}</h1><p class="sotto">Anno scolastico {{ $e->annoScolastico->nome }}</p>
<div class="testo">{!! $testo !!}</div>
@if ($e->tipo === 'classe')
    @foreach ($e->collegi->groupBy('classe_id') as $suoi)
        @php($colonne = $suoi->sortBy(fn ($c) => $c->componente === 'studenti' ? 0 : 1))
        <table class="blocco"><tr><td class="fascia" colspan="{{ $colonne->count() }}">{{ $suoi->first()->classe->nome }} <small>{{ $suoi->first()->classe->indirizzo }}</small></td></tr>
        <tr>@foreach ($colonne as $c)<td class="colonna" style="width:{{ 100 / $colonne->count() }}%"><b class="t">{{ mb_strtoupper($c->componente_nome) }}</b><br>@forelse ($attivi($c) as $n){{ $n->nome }}<br>@empty<span class="vuoto">Nessun eletto</span>@endforelse</td>@endforeach</tr></table>
    @endforeach
@else
    @if ($e->tipo === 'istituto' || $e->tipo === 'garanzia')<table class="blocco"><tr><td class="fascia">Dirigente scolastico</td></tr><tr><td class="colonna">{{ nome_dirigente($e->proclamata_il) }}, {{ $e->tipo === 'istituto' ? 'membro di diritto' : 'presidente' }}</td></tr></table>@endif
    @foreach ($e->collegi as $c)<table class="blocco"><tr><td class="fascia" colspan="2">{{ $c->componente_nome }}</td></tr>
        <tr>@forelse ($attivi($c)->values()->split(2) as $meta)<td class="colonna" style="width:50%">@foreach ($meta as $n){{ $n->nome }}@if ($n->candidato?->lista) <small>(lista {{ $n->candidato->lista->romano }})</small>@endif<br>@endforeach</td>@empty<td class="colonna"><span class="vuoto">Nessun eletto</span></td>@endforelse @if ($attivi($c)->count() === 1)<td class="colonna" style="width:50%"></td>@endif</tr></table>@endforeach
@endif
@include('pdf.elezioni.firma', ['quando' => $e->proclamata_il])</x-pdf>
