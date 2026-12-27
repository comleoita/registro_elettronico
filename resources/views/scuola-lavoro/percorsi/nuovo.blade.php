<x-layout :titolo="'Nuovo percorso, '.$classe->nome" :percorso="['Scuola-lavoro' => route('scuola-lavoro.index'), $classe->nome => route('scuola-lavoro.classe', $classe)]">
    @if ($convenzioni->isEmpty())<div class="alert alert-warning">Nessuna convenzione firmata e valida: prima serve quella con la struttura. <a href="{{ route('scuola-lavoro.strutture.index') }}">Strutture e convenzioni</a></div>@else
    <form method="post" action="{{ route('scuola-lavoro.percorsi.store', $classe) }}">@csrf
        <x-scheda titolo="Studenti"><fieldset class="scelta-alunni" data-gruppo-caselle><legend class="visually-hidden">Studenti</legend>@foreach ($alunni as $a)<label><input type="checkbox" name="alunni[]" value="{{ $a->id }}" @checked(in_array($a->id, old('alunni', [$scelto])))> {{ $a->nominativo }}</label>@endforeach</fieldset><p class="small text-secondary mt-2 mb-0">Con più studenti si crea un percorso, e un patto formativo, per ciascuno.</p></x-scheda>
        <x-scheda titolo="Percorso"><div class="row">
            <x-scelta nome="convenzione_id" etichetta="Struttura e convenzione" col="col-12" vuoto="Scegli" required :opzioni="$convenzioni->mapWithKeys(fn ($c) => [$c->id => $c->struttura->nome.', fino al '.$c->al->format('d/m/Y').($c->struttura->liberi === null ? '' : ', posti liberi: '.$c->struttura->liberi)])" />
            @include('scuola-lavoro.percorsi.campi', ['p' => null])</div><button class="btn btn-primary">Crea e prepara il patto formativo</button></x-scheda></form>@endif
</x-layout>
