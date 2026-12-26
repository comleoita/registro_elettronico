@include('home.riunioni')
<x-scheda titolo="Circolari e comunicazioni">
    @if ($daLeggere)<p><strong>{{ $daLeggere }}</strong> da leggere.</p>@endif
    @forelse ($circolari as $c)
        <p class="mb-3"><a href="{{ route('circolari.show', $c) }}" @class(['fw-bold' => ! $c->pivot->letta_il])>{{ $c->titolo }}</a><br><small class="text-secondary">{{ $c->protocollo }} del @giorno($c->pubblicata_il)@if (! $c->pivot->letta_il) - da leggere @endif</small></p>
    @empty
        <p class="text-secondary">Nessuna comunicazione ricevuta.</p>
    @endforelse
    <a href="{{ route('circolari.index') }}">Tutte le circolari</a>
</x-scheda>
