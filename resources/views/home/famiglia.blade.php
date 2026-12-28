<x-layout :titolo="'Buongiorno, '.auth()->user()->nome">
    @include('moduli.home')
    @includeWhen(modulo('corsi'), 'corsi.home')
    <div class="row">
        <div class="col-lg-8">
            @forelse ($alunni as $r)
                <x-scheda :titolo="$r['alunno']->nominativo.($r['classe'] ? ' - '.$r['classe']->nome : '')">
                    @if (! modulo('registro'))<p class="mb-0">Comunicazioni, moduli e gli altri servizi della scuola sono nel menu.</p>
                    @elseif ($r['classe'])
                        @if ($alunni->count() > 1)<p class="d-flex flex-wrap gap-2 mb-4">@foreach (['voti' => 'Voti', 'assenze' => 'Assenze', 'agenda' => 'Agenda', 'documenti' => 'Pagelle', 'colloqui' => 'Colloqui'] as $s => $n)<a class="btn btn-outline-primary btn-sm" href="{{ route('famiglia.show', [$r['alunno'], $s]) }}">{{ $n }}</a>@endforeach</p>@endif
                        <div class="numeri">
                            <div><strong>{{ $r['frequenza']['assenze'] }}</strong>Giorni di assenza</div>
                            <div><strong>{{ $r['frequenza']['da_giustificare'] }}</strong><a href="{{ route('famiglia.show', [$r['alunno'], 'assenze']) }}">Da giustificare</a></div>
                            <div><strong>{{ \App\Support\Valutazione::numero($r['frequenza']['percentuale'], 1) }}%</strong>Assenze sul monte ore</div>
                        </div>
                        <h3 class="h6">Ultimi voti</h3>
                        @forelse ($r['voti'] as $v)<p class="mb-1"><x-voto :voto="$v" /> {{ $v->materia->nome }} <small class="text-secondary">@giorno($v->data)</small></p>@empty<p class="text-secondary">Nessun voto.</p>@endforelse
                        <h3 class="h6 mt-4">Prossimi sette giorni</h3>
                        @forelse ($r['agenda'] as $e)<p class="mb-1"><strong>{{ $e->data->translatedFormat('D j M') }}</strong> {{ etichetta('tipi_evento', $e->tipo) }}{{ $e->materia ? ' di '.$e->materia->nome : '' }}: {{ $e->titolo }}</p>@empty<p class="text-secondary">Nessun impegno.</p>@endforelse
                    @else
                        <p>Nessuna iscrizione nell'anno scolastico in corso.</p>
                    @endif
                </x-scheda>
            @empty
                <p>Nessuno studente collegato a questa utenza: rivolgersi alla segreteria.</p>
            @endforelse
        </div>
        <div class="col-lg-4">@include('home.circolari')</div>
    </div>
</x-layout>
