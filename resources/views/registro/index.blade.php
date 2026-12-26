<x-layout titolo="Registro di classe">
    @if ($mie->isNotEmpty())<h2 class="h5">Le mie classi</h2><div class="griglia-schede mb-5">@foreach ($mie as $c)<a href="{{ route('registro.show', $c) }}"><strong>{{ $c->nome }}</strong><br><small class="text-secondary">{{ $c->indirizzo }}</small></a>@endforeach</div>@endif
    @if ($altre->isNotEmpty())
        <h2 class="h5">{{ auth()->user()->gestione() ? 'Tutte le classi' : 'Firma in sostituzione' }}</h2>
        @unless (auth()->user()->gestione())<p>Classi in cui non insegni: puoi firmare un'ora in sostituzione e fare l'appello di quel giorno.</p>@endunless
        <div class="griglia-schede">@foreach ($altre as $c)<a href="{{ route('registro.show', $c) }}"><strong>{{ $c->nome }}</strong><br><small class="text-secondary">{{ $c->indirizzo }}</small></a>@endforeach</div>
    @endif
    @if ($mie->isEmpty() && $altre->isEmpty())<p>Nessuna classe disponibile.</p>@endif
</x-layout>
