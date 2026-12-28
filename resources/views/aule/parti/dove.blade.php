{{-- Ricerca di un'aula: la stessa per il registro e per il sito. Ciò che arriva qui è già filtrato per chi guarda. --}}
@inject('pianta', 'App\Services\Aule\Pianta')
<form action="{{ route($rotta) }}" role="search" class="dove-cerca"><label for="dove-q">Quale aula cerchi?</label><div class="d-flex gap-2"><input class="form-control" type="search" id="dove-q" name="q" value="{{ $q }}" maxlength="60" placeholder="Aula 12, palestra, laboratorio" list="dove-aule"><button class="btn btn-primary">Cerca</button></div>
    <datalist id="dove-aule">@foreach ($dove->aule($chi) as $x)<option value="{{ $x->nome }}">@endforeach</datalist></form>
@if ($a)
    <section class="dove-scelta" aria-labelledby="dove-nome"><h2 class="h4" id="dove-nome">{{ $a->nome }}</h2>
        <dl class="dove-dati">
            @if ($a->spazio)<div><dt>Piano</dt><dd>{{ $a->spazio->piano->nome_completo }}</dd></div>@endif
            @if ($a->sede && $a->sede !== $a->spazio?->piano->edificio->nome)<div><dt>Plesso</dt><dd>{{ $a->sede }}</dd></div>@endif
            @if ($a->posti)<div><dt>Posti</dt><dd>{{ $a->posti }}</dd></div>@endif
            @if ($a->raggiungibile() !== null)<div><dt>Senza scale</dt><dd>{{ $a->raggiungibile() ? 'Sì' : 'No' }}</dd></div>@endif
            @if ($chi?->personale() && $a->classi->isNotEmpty())<div><dt>Classe</dt><dd>{{ $a->classi->pluck('nome')->join(', ') }}</dd></div>@endif
        </dl>
        @if ($indicazioni)<ul class="mb-0">@foreach ($indicazioni as $i)<li>{{ $i }}.</li>@endforeach</ul>@endif
        @if (! $a->spazio)<p class="mb-0">La posizione non è ancora indicata sulla pianta.</p>@endif
        @if ($eventi->isNotEmpty())<h3 class="h6 mt-3">Prossimi eventi</h3><ul class="mb-0">@foreach ($eventi as $e)<li><a href="{{ $e['url'] }}">{{ $e['titolo'] }}</a>, {{ $e['quando'] }}</li>@endforeach</ul>@endif
    </section>
@elseif ($q !== '')
    <p role="status">{{ $aule->isEmpty() ? 'Nessuna aula trovata per "'.$q.'".' : $aule->count().' aule trovate.' }}</p>
@endif
@if ($piano)
    @if ($piani->count() > 1)<nav aria-label="Piani" class="dove-piani">@foreach ($piani as $p)<a @class(['btn btn-xs', $p->is($piano) ? 'btn-primary' : 'btn-outline-primary']) @if ($p->is($piano)) aria-current="page" @endif href="{{ route($rotta, ['piano' => $p->id]) }}">{{ $p->nome_completo }}</a>@endforeach</nav>@endif
    <figure class="dove-pianta">{!! $pianta->svg($spazi, fn ($s) => array_filter([$dove->nome($s, $chi)]), ['evidenzia' => $a?->spazio?->id, 'indirizzo' => fn ($s) => $s->aula_id && $s->aula?->attiva ? route($rotta, ['aula' => $s->aula_id]) : null, 'gruppo' => 'Pianta: '.$piano->nome_completo]) !!}
        @if ($piano->edificio->mappa)<figcaption>Perimetro ricavato dalla mappa catastale. {{ \App\Services\Aule\Catasto::FONTE }}.</figcaption>@endif</figure>
@endif
@if (! $a && $aule->isNotEmpty())
    <h2 class="h5">{{ $q === '' ? 'Tutte le aule' : 'Aule trovate' }}</h2>
    <ul class="dove-elenco">@foreach ($aule as $x)<li><a href="{{ route($rotta, ['aula' => $x->id]) }}">{{ $x->nome }}</a><small>{{ collect([$x->spazio?->piano->nome_completo ?? $x->sede, $x->posti ? $x->posti.' posti' : null])->filter()->join(', ') }}</small></li>@endforeach</ul>
@endif
