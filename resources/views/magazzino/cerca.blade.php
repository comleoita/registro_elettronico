<x-layout titolo="Cerca nel magazzino" :percorso="['Magazzino' => route('magazzino.index')]">
    @include('magazzino.cercatore', ['fuoco' => true])
    @if ($articoli->isEmpty() && $beni->isEmpty())<p>Nessun risultato per "{{ $q }}".</p>@endif
    @if ($articoli->isNotEmpty())<x-scheda titolo="Materiale"><ul class="da-fare">@foreach ($articoli as $a)<li><a href="{{ route('magazzino.articoli.show', $a) }}">{{ $a->nome }}</a>: {{ $a->giacenza }} {{ $a->unita }}{{ $a->posto ? ', '.$a->posto : '' }}</li>@endforeach</ul></x-scheda>@endif
    @if ($beni->isNotEmpty())<x-scheda titolo="Beni"><ul class="da-fare">@foreach ($beni as $b)<li><a href="{{ route('magazzino.beni.show', $b) }}">{{ $b->codice }} {{ $b->nome }}</a>{{ $b->aperto ? ', affidato a '.$b->aperto->affidamento->persona : ($b->dove ? ', '.$b->dove : '') }}{{ $b->dismesso_il ? ' (dismesso)' : '' }}</li>@endforeach</ul></x-scheda>@endif
</x-layout>
