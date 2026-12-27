{{-- Un materiale, compito o quiz in elenco. Per docenti e dirigenza mostra quanti hanno consegnato, per gli altri lo stato della consegna. --}}
@php
    $icone = ['materiale' => 'materiali', 'compito' => 'compiti', 'quiz' => 'consultazioni'];
    $personale = ! auth()->user()->famiglia();
    $consegna = $personale ? null : $e->consegne->first();
    $parti = [];
    if ($conCorso ?? false) { $parti[] = $e->corso->nome.($personale ? ' '.$e->corso->sottotitolo : ''); }
    if ($e->scadenza) { $parti[] = 'entro '.($e->scadenza->isToday() ? 'oggi' : ($e->scadenza->isTomorrow() ? 'domani' : $e->scadenza->translatedFormat('l j F'))).' alle '.$e->scadenza->format('H:i'); }
    if ($personale && $e->programmato()) { $parti[] = 'esce il '.$e->pubblicato_il->format('d/m/Y H:i'); }
    if ($personale && ! $e->per_tutti) { $parti[] = 'solo per alcuni'; }
@endphp
<li class="corso-riga" id="elemento-{{ $e->id }}">
    <span class="corso-icona" style="--tinta: {{ $e->corso->tinta }}"><x-icona :nome="$icone[$e->tipo]" /></span>
    <div class="corso-riga-testo"><a href="{{ route('corsi.elementi.show', array_filter([$e, 'alunno' => ($alunno ?? null)?->id])) }}">{{ $e->titolo }}</a>@if ($parti)<small>{{ ucfirst(implode(' · ', $parti)) }}</small>@endif</div>
    <div class="corso-riga-stato">
        @if ($personale)
            @if (! $e->pubblicato_il)<span class="stato">Bozza</span>@elseif ($e->programmato())<span class="stato corso-stato-bozza">Programmato</span>@elseif ($e->valutabile() && isset($e->attesa))
                @if ($e->attesa)<a class="stato corso-stato-consegnata" href="{{ route('corsi.elementi.show', $e) }}">{{ $e->attesa }} da correggere</a>@elseif (isset($e->consegnati))<span class="stato">{{ $e->consegnati }} {{ $e->consegnati === 1 ? 'consegnato' : 'consegnati' }}</span>@endif
            @endif
        @elseif ($e->valutabile())
            @include('corsi.stato', ['stato' => \App\Models\Corsi\Consegna::situazione($e, $consegna)])
        @endif
        {{ $coda ?? '' }}
    </div>
</li>
