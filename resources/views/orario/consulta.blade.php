{{-- Ricerca, scelta e griglia: usate dal registro e dal sito della scuola. --}}
    <form class="ricerca-orario" role="search" action="{{ route('orari') }}">
        <label for="cerca-orario">Cerca un docente, una classe o un'aula</label>
        <div class="d-flex gap-2"><input class="form-control" type="search" id="cerca-orario" name="q" value="{{ $cerca }}" list="elenco-orario" placeholder="Ad esempio 3A, Rossi, palestra" autocomplete="off"><button class="btn btn-primary btn-sm">Cerca</button></div>
        <datalist id="elenco-orario">@foreach ($soggetti as $lista)@foreach ($lista as $n)<option value="{{ $n }}">@endforeach @endforeach</datalist>
    </form>
    <div class="scelta-orario">
        @foreach (['classe' => 'Classe', 'docente' => 'Docente', 'aula' => 'Aula'] as $t => $n)
            @if ($soggetti[$t]->isNotEmpty())<form action="{{ route('orari') }}"><input type="hidden" name="tipo" value="{{ $t }}"><label for="o-{{ $t }}">{{ $n }}</label><select id="o-{{ $t }}" name="id" data-invia><option value="">Scegli</option>@foreach ($soggetti[$t] as $k => $v)<option value="{{ $k }}" @selected($tipo === $t && $id === $k && $cerca === '')>{{ $v }}</option>@endforeach</select></form>@endif
        @endforeach
    </div>
    @if ($cerca !== '')
        <x-scheda :titolo="'Risultati per '.$cerca">@forelse ($trovati as $r)<a class="btn btn-outline-primary btn-xs me-2 mb-2" href="{{ route('orari', ['tipo' => $r['tipo'], 'id' => $r['id']]) }}">{{ $r['nome'] }}</a>@empty<p class="mb-0">Nessun docente, classe o aula corrisponde.</p>@endforelse</x-scheda>
    @elseif ($nome)
        <h2 class="h4">{{ $nome }}{{ $gruppo ? ' '.$gruppo->nome : '' }}</h2>
        @if ($gruppi->isNotEmpty())<div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Gruppi della classe articolata">@foreach ([0 => 'Tutta la classe'] + $gruppi->pluck('nome', 'id')->all() as $k => $n)<a @class(['btn btn-xs', ($gruppo?->id ?? 0) === $k ? 'btn-primary' : 'btn-outline-primary']) @if (($gruppo?->id ?? 0) === $k) aria-current="true" @endif href="{{ route('orari', ['tipo' => 'classe', 'id' => $id, 'gruppo' => $k]) }}">{{ $n }}</a>@endforeach</div>@endif
        @foreach ($adesso as $l)<p class="mb-2">Adesso ({{ $oraAdesso->numero }}ª ora): <strong>{{ $l->cattedra->classe_gruppo }}</strong>, {{ $l->cattedra->materia->nome }}, {{ $l->cattedra->docente->nominativo }}{{ $l->locale ? ', '.$l->locale : '' }}.</p>@endforeach
        @if ($lezioni->isEmpty() && ! $disposizioni)<p>Nessuna lezione in orario.</p>@else @include('orario.griglia')@endif
        @if ($impegni->isNotEmpty())<x-scheda titolo="Altri impegni del locale" class="mt-4"><ul class="mb-0">@foreach ($impegni as $i)<li>{{ $i['data']->format('d/m/Y') }}, {{ $i['inizio'] }} - {{ $i['fine'] }}: {{ $i['cosa'] }}</li>@endforeach</ul></x-scheda>@endif
    @else<p>L'orario non è ancora stato pubblicato.</p>@endif
