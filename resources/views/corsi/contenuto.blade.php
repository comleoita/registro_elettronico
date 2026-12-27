{{-- Testo, link e file di un elemento. --}}
@if ($elemento->testo || $elemento->link || $elemento->allegati->isNotEmpty() || $elemento->materiale)
    <x-scheda>
        @if ($elemento->testo)<div class="testo-formattato mb-3">{!! $elemento->testo !!}</div>@endif
        @if ($elemento->link)<p><a class="corso-link" href="{{ $elemento->link }}" target="_blank" rel="noopener noreferrer"><x-icona nome="materiali" />{{ \Illuminate\Support\Str::limit(preg_replace('#^https?://(www\.)?#', '', $elemento->link), 70) }}</a></p>@endif
        @include('corsi.file', ['file' => $elemento->allegati, 'togli' => false])
        @if ($m = $elemento->materiale)
            <p class="mb-1"><strong>{{ $m->titolo }}</strong></p>@if ($m->descrizione)<p class="testo-libero">{{ $m->descrizione }}</p>@endif
            @if ($m->link)<p><a class="corso-link" href="{{ $m->link }}" target="_blank" rel="noopener noreferrer"><x-icona nome="materiali" />{{ \Illuminate\Support\Str::limit(preg_replace('#^https?://(www\.)?#', '', $m->link), 70) }}</a></p>@endif
            @include('corsi.file', ['file' => $m->allegati, 'materiale' => $elemento, 'togli' => false])
        @endif
    </x-scheda>
@endif
@if ($elemento->griglia)
    <details class="scheda corso-nuovo"><summary>Come sarà valutato</summary><ul class="mb-0">@foreach ($elemento->griglia['criteri'] as $c)<li><strong>{{ $c['nome'] }}</strong>{{ $c['descrizione'] ? ': '.$c['descrizione'] : '' }}</li>@endforeach</ul><p class="mt-2 mb-0 small">Livelli: {{ implode(', ', array_column($elemento->griglia['livelli'], 'nome')) }}.</p></details>
@endif
