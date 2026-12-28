@php
    $scelti = old('criteri', $esito?->credito !== null ? ($esito->criteri_credito ?? []) : $risultano);
    $credito = (int) old('credito', $esito?->credito ?? $creditoProposto);
@endphp
<div class="col-12"><h3 class="h6">Credito scolastico</h3>
    @if ($triennio)<p>Triennio: {{ \App\Services\CreditiTriennio::testo($triennio) }}. @if ($triennio['mancano'])<a href="{{ route('alunni.show', $alunno) }}#credito">Inserisci i crediti mancanti</a>@endif</p>@endif
    @if (! $banda)<p class="text-secondary">Con la media attuale non c'è una fascia di credito.</p>
    @else
        <p>La media di {{ \App\Support\Valutazione::numero($media) }} dà una fascia da {{ $banda[0] }} a {{ $banda[1] }}. Il massimo richiede almeno 9 in comportamento e {{ $minimoCriteri === 1 ? 'un criterio' : $minimoCriteri.' criteri' }} fra quelli della scuola. Se cambi voti o comportamento, salva prima di scegliere.</p>
        <div class="d-flex flex-wrap gap-4 mb-3">@foreach (['Minimo', 'Massimo'] as $i => $n)<div class="form-check mt-0"><input type="radio" id="credito-{{ $i }}" name="credito" value="{{ $banda[$i] }}" @checked($credito === $banda[$i])><label for="credito-{{ $i }}"><strong>{{ $banda[$i] }}</strong> - {{ $n }}</label></div>@endforeach</div>
        <fieldset class="mb-4"><legend class="h6">Criteri per il massimo</legend>
            @foreach ($criteri as $i => $c)<div class="form-check"><input type="checkbox" id="criterio-{{ $i }}" name="criteri[]" value="{{ $c }}" @checked(in_array($c, $scelti, true))><label for="criterio-{{ $i }}">{{ $c }}@if (in_array($c, $risultano, true)) <small class="text-secondary">risulta dal registro</small>@endif</label></div>@endforeach
        </fieldset>
    @endif
</div>
<x-campo nome="motivazione_credito" etichetta="Annotazione sul credito" :valore="$esito?->motivazione_credito" col="col-12" />
