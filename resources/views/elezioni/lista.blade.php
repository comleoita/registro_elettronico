<x-layout :titolo="'Nuova lista: '.$c->in_frase" :percorso="['Elezioni' => route('elezioni.index'), $e->titolo => route('elezioni.show', $e)]">
    <form method="post" action="{{ route('elezioni.liste.store', $c) }}">@csrf
        <x-scheda><div class="row"><x-campo nome="motto" etichetta="Motto della lista" maxlength="120" col="col-12" required /></div>
            <h2 class="h6">Candidati, da 1 a {{ $c->candidatiMassimi() }}, nell'ordine della lista</h2>
            @include('elezioni.persone', ['url' => route('elezioni.elettori.cerca', $c), 'nome' => 'candidati[]', 'massimo' => $c->candidatiMassimi(), 'scelti' => $c->elettori()->whereIn('id', array_filter((array) old('candidati'), 'is_numeric'))->get()->map(fn ($x) => ['valore' => $x->id, 'nome' => $x->nome])->all()])
            <p class="small">Ogni candidato riceve un avviso e deve accettare. Servono {{ $firme === 1 ? 'una firma' : "$firme firme" }} di elettori della stessa componente{{ $conduce ? '' : '; la tua è già compresa' }}.</p>
            @if ($conduce)<div class="row"><x-spunta nome="carta" etichetta="Lista presentata su carta: accettazioni e firme già raccolte" :valore="(bool) old('carta')" col="col-md-8" /><x-campo nome="firme_carta" etichetta="Firme su carta" tipo="number" min="0" max="2000" col="col-md-4" /></div>@endif
        </x-scheda>
        <button class="btn btn-primary">Salva la lista</button>
    </form>
</x-layout>
