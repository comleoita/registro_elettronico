@php
    $molti = $c->modo === 'tutti' && $c->candidati->count() > 12;
    // Nella propria classe serve sapere di chi è genitore; nelle altre schede bastano i nomi, con la classe per gli studenti.
    $nota = fn ($x) => $c->componente === 'studenti' || $c->modo === 'tutti' ? $x->elettore->nota : null;
    $tipo = $c->preferenze === 1 ? 'radio' : 'checkbox';
@endphp
<x-layout :titolo="$e->titolo">
    <p class="lead">{{ $c->nome }}. @if ($c->modo === 'liste')Scegli una lista{{ $c->preferenze === 1 ? ' e, se vuoi, una persona' : " e, se vuoi, fino a {$c->preferenze} persone" }}.@else{{ $c->preferenze === 1 ? 'Scegli una persona' : "Scegli fino a {$c->preferenze} persone" }}.@endif</p>
    <form method="post" action="{{ $azione }}" class="scheda-voto" data-voto="{{ $c->preferenze }}" data-conferma="Inviare il voto? Dopo non si può cambiare." autocomplete="off">@csrf
        @if ($c->modo === 'liste')
            @foreach ($c->liste as $l)<fieldset class="lista-voto"><legend class="visually-hidden">Lista {{ $l->romano }}</legend>
                <label class="voce-voto intesta"><input type="radio" name="lista" value="{{ $l->id }}"><span><strong>Lista {{ $l->romano }}</strong> {{ $l->motto }}</span></label>
                @foreach ($l->candidati->where('stato', 'ammessa') as $x)<label class="voce-voto"><input type="checkbox" name="preferenze[]" value="{{ $x->id }}" data-lista="{{ $l->id }}"><span>{{ $x->nome }}@if ($n = $nota($x)) <small>{{ $n }}</small>@endif</span></label>@endforeach
            </fieldset>@endforeach
        @else
            @if ($molti)<div class="form-group"><label class="active" for="filtra-voto">Cerca un nome</label><input type="search" class="form-control" id="filtra-voto" data-filtra-voto></div>@endif
            <fieldset class="lista-voto"><legend class="visually-hidden">Persone tra cui scegliere</legend>@foreach ($c->candidati->sortBy('nome') as $x)<label class="voce-voto"><input type="{{ $tipo }}" name="preferenze[]" value="{{ $x->id }}"><span>{{ $x->nome }}@if ($n = $nota($x)) <small>{{ $n }}</small>@endif</span></label>@endforeach</fieldset>
        @endif
        <fieldset class="lista-voto"><legend class="visually-hidden">Scheda bianca</legend><label class="voce-voto"><input type="checkbox" name="bianca" value="1"><span>Scheda bianca</span></label></fieldset>
        <button class="btn btn-primary btn-lg w-100">Vota</button>
        <p class="small mt-3 mb-0">Il voto è segreto: il registro sa che hai votato, non per chi.</p>
    </form>
</x-layout>
