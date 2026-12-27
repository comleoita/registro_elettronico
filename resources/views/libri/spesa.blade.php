{{-- Conto di una classe o di un gruppo: $c da LibriDiTesto::conto(). --}}
@php($euro = fn ($v) => number_format($v, 2, ',', '.').' €')
<link rel="stylesheet" href="{{ risorsa('css/libri.css') }}">
<div class="spesa">
    @if ($c->gruppo)<h3 class="h6">{{ $c->gruppo }}</h3>@endif
    <div class="spesa-cifre"><strong>{{ $euro($c->spesa) }}</strong><span>@if ($c->tetto !== null)su un tetto di {{ $euro($c->tetto) }}@else da acquistare @endif</span></div>
    @if ($c->tetto)
        <div class="spesa-barra {{ $c->esito }}" aria-hidden="true"><span style="width: {{ min(100, round($c->spesa / $c->massimo * 100, 1)) }}%"></span><i style="left: {{ round($c->tetto / $c->massimo * 100, 1) }}%"></i></div>
        <p class="spesa-testo-{{ $c->esito }}">{{ match ($c->esito) { 'entro' => 'Entro il tetto: restano '.$euro($c->tetto - $c->spesa).'.', 'motivare' => 'Supera il tetto di '.$euro($c->spesa - $c->tetto).'. È ammesso fino a '.$euro($c->massimo).', con motivazione del collegio e approvazione del consiglio di istituto.', default => 'Supera di '.$euro($c->spesa - $c->massimo).' il massimo consentito, che è '.$euro($c->massimo).'. Va ridotta.' } }}</p>
        @if ($c->riduzione)<p>Il tetto di {{ $euro($c->base) }} è ridotto del {{ $c->riduzione }}% perché {{ $c->riduzione === 30 ? 'tutti i testi sono solo digitali' : 'tutti i testi hanno anche la versione digitale' }}.</p>@endif
    @elseif ($e->ordine !== 'primaria')<p>Il tetto di questo percorso non è nella tabella: indicalo in "Dati dell'elenco".</p>@endif
    @if ($c->provvisorio)<p>Importi del {{ $c->provvisorio }}/{{ $c->provvisorio + 1 }}, in attesa di quelli nuovi.</p>@endif
    @if ($c->senzaPrezzo)<p class="spesa-testo-motivare">{{ $c->senzaPrezzo === 1 ? 'Un libro è senza prezzo' : $c->senzaPrezzo.' libri sono senza prezzo' }}: la spesa non è completa.</p>@endif
    @if ($c->senzaVersione && $c->base)<p>{{ $c->senzaVersione === 1 ? 'Di un libro' : 'Di '.$c->senzaVersione.' libri' }} non è indicata la versione. Se tutti i testi sono misti, carta e digitale, il tetto scende a {{ $euro($c->ridotto) }}.</p>@endif
</div>
