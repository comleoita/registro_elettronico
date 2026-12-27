<x-corso :corso="$corso" scheda="valutazioni">
    @foreach ($alunni as $a)
        @php($suoi = $elementi->filter(fn ($e) => $e->destinatoA($a)))
        <section class="corso-gruppo">@if ($alunni->count() > 1)<h2 class="h5">{{ $a->nome }}</h2>@endif
            @if ($suoi->isEmpty())<div class="corso-vuoto"><x-icona nome="voti" classe="icon-primary" /><p>Non ci sono ancora valutazioni.</p></div>@endif
            <ul class="corso-righe">@foreach ($suoi as $e)
                @php($c = $e->consegne->firstWhere('alunno_id', $a->id))
                @php($s = \App\Models\Corsi\Consegna::situazione($e, $c))
                <li class="corso-riga"><div class="corso-riga-testo"><a href="{{ route('corsi.elementi.show', [$e, 'alunno' => $a->id]) }}">{{ $e->titolo }}</a>@if ($c?->stato === 'restituita' && $c->giudizio)<small>{{ \Illuminate\Support\Str::limit($c->giudizio, 140) }}</small>@endif</div>
                    <div class="corso-riga-stato">@if ($c?->stato === 'restituita' && $c->voto !== null)<span class="voto voto-{{ $c->colore }}">{{ $c->voto_testo }}</span>@else @include('corsi.stato', ['stato' => $s]) @endif</div></li>
            @endforeach</ul></section>
    @endforeach
    <p class="small text-secondary">Fanno media solo i voti che il docente riporta nel registro.</p>
</x-corso>
