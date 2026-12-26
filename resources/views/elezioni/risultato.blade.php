{{-- Esito di un collegio: prima della proclamazione con i voti, per chi conduce. --}}
@php
    $eletti = $c->candidati->where('eletto', true)->sortBy('posizione');
    $attivi = $c->nomine->sortBy('id');
@endphp
<h4 class="etichetta-componente">{{ $c->componente_nome }}</h4>
@if ($e->stato === 'proclamata')
    <ul>@forelse ($attivi as $n)<li>@if ($n->stato === 'in_carica'){{ $n->nome }}@else<s>{{ $n->nome }}</s> <small>({{ mb_strtolower(\App\Models\Elezioni\Nomina::STATI[$n->stato]) }})</small>@endif
        @if ($dirige)<span class="d-inline-flex gap-1"><a class="btn btn-link btn-xs" href="{{ route('elezioni.nomine.decreto', $n) }}">Decreto</a>@if ($n->stato === 'in_carica')<button type="button" class="btn btn-link btn-xs" data-modale="#modale-sostituisci" data-dati="{{ json_encode(['azione' => route('elezioni.nomine.sostituisci', $n), 'titolo' => $n->nome]) }}">Sostituisci</button>@endif</span>@endif</li>@empty<li class="text-secondary">Nessun eletto</li>@endforelse</ul>
@else<ul>@forelse ($eletti as $x)<li><strong>{{ $x->nome }}</strong></li>@empty<li class="text-secondary">Nessun eletto</li>@endforelse</ul>@endif
@if ($conduce)<p class="small mb-1">Votanti {{ $c->votanti }} su {{ $c->aventi }}, schede {{ $c->schede }}{{ $c->votiNascosti() ? '' : ", bianche {$c->bianche}".($c->nulle ? ", nulle {$c->nulle}" : '') }}.</p>
    @if ($c->votiNascosti())<p class="small mb-0">Hanno votato in meno di {{ config('elezioni.minimo_votanti') }}: i voti di ciascuno non si mostrano, per la segretezza.</p>
    @elseif ($c->votanti)<details class="small"><summary>Voti</summary><ul>
        @if ($c->modo === 'liste')@foreach ($c->liste->where('stato', 'ammessa') as $l)<li>{{ $l->nome }}: {{ $l->voti }} voti, {{ $l->posti === 1 ? 'un posto' : "{$l->posti} posti" }}<ul>@foreach ($c->candidati->where('lista_id', $l->id)->sortBy('posizione') as $x)<li>{{ $x->nome }}: {{ $x->voti }}</li>@endforeach</ul></li>@endforeach
        @else @foreach ($c->candidati->where('voti', '>', 0)->sortBy('posizione') as $x)<li>{{ $x->nome }}: {{ $x->voti }}</li>@endforeach @endif
    </ul></details>@endif @endif
