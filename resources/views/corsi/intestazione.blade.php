@php
    $quizRegole = $elemento->tipo !== 'quiz' ? [] : array_filter([$elemento->domande->count() === 1 ? '1 domanda' : $elemento->domande->count().' domande', $elemento->regola('durata') ? $elemento->regola('durata').' minuti' : null,
        ($n = ($elemento->quiz ?? [])['tentativi'] ?? null) ? ($n === 1 ? 'un solo tentativo' : "$n tentativi, vale il migliore") : 'tentativi liberi']);
@endphp
<ul class="corso-dati">
    <li>{{ \App\Models\Corsi\Elemento::TIPI[$elemento->tipo] }}{{ $elemento->argomento ? ' · '.$elemento->argomento->titolo : '' }}</li>
    @if ($elemento->scadenza)<li><strong>Entro {{ $elemento->scadenza->translatedFormat('l j F, H:i') }}</strong></li>@endif
    @if ($quizRegole)<li>{{ ucfirst(implode(', ', $quizRegole)) }}</li>@endif
    @if ($elemento->autore)<li>{{ $elemento->autore->nominativo }}</li>@endif
</ul>
