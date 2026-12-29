<x-layout :titolo="$b->nome" :percorso="['Materiale e beni' => route('magazzino.mie')]">
    <x-scheda titolo="Bene affidato a te"><dl class="row mb-0">
        <dt class="col-sm-3">Numero</dt><dd class="col-sm-9">{{ $b->codice }}</dd>@if ($b->seriale)<dt class="col-sm-3">Matricola</dt><dd class="col-sm-9">{{ $b->seriale }}</dd>@endif
        <dt class="col-sm-3">Dove</dt><dd class="col-sm-9">{{ $b->dove ?: '-' }}</dd><dt class="col-sm-3">Dal</dt><dd class="col-sm-9">@giorno($b->aperto->affidamento->dal)</dd>
        <dt class="col-sm-3">Verbale</dt><dd class="col-sm-9 mb-0"><a href="{{ route('magazzino.affidamenti.verbale', $b->aperto->affidamento_id) }}">Scarica il verbale di consegna</a></dd>
    </dl></x-scheda>
    <p>Se si rompe o si perde, avvisa subito chi cura il magazzino.</p>
</x-layout>
