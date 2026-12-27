<x-layout titolo="Libri di testo">
    @forelse ($figli as $f)
        @if ($figli->count() > 1)<h2 class="h4">{{ $f['alunno']->nome }}</h2>@endif
        @forelse ($f['elenchi'] as $e)
            @php($c = $e->conti()->firstWhere('gruppo', $f['gruppo']) ?? $e->conti()->first())
            <x-scheda titolo="{{ $e->nome }}, anno scolastico {{ $e->anno_scolastico }}"><x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('libri.pdf', $e) }}">Scarica PDF</a></x-slot:azioni>
                @if ($e->anno_inizio > $corrente)<p>È l'elenco della classe successiva: aspetta l'esito dello scrutinio prima di acquistare.</p>@endif
                <p>Spesa per i libri da acquistare: <strong>{{ number_format($c->spesa, 2, ',', '.') }} €</strong>.</p>
                @include('libri.libri', ['righe' => $e->adozioni->filter(fn ($a) => $a->gruppo === null || $a->gruppo === $f['gruppo'])->sortBy('consigliato'), 'u' => null])</x-scheda>
        @empty<x-scheda><p class="mb-0">L'elenco dei libri non è ancora stato pubblicato.</p></x-scheda>@endforelse
    @empty<x-scheda><p class="mb-0">Nessuna iscrizione nell'anno in corso.</p></x-scheda>@endforelse
    @include('libri.fonte', ['libri' => $figli->flatMap(fn ($f) => $f['elenchi']->flatMap(fn ($e) => $e->adozioni->pluck('libro')))])
</x-layout>
