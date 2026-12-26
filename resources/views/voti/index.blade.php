<x-layout titolo="Voti">
    @if ($cattedre->isNotEmpty())<h2 class="h5">Le mie materie</h2><div class="griglia-schede mb-5">@foreach ($cattedre as $c)<a href="{{ route('voti.show', $c) }}"><strong>{{ $c->classe->nome }}</strong> {{ $c->materia_gruppo }}</a>@endforeach</div>@endif
    @if ($classi->isNotEmpty())<h2 class="h5">Quadro voti per classe</h2><div class="griglia-schede">@foreach ($classi as $c)<a href="{{ route('voti.classe', $c) }}"><strong>{{ $c->nome }}</strong><br><small class="text-secondary">{{ $c->indirizzo }}</small></a>@endforeach</div>@endif
    @if ($cattedre->isEmpty() && $classi->isEmpty())<p>Nessuna materia assegnata.</p>@endif
</x-layout>
