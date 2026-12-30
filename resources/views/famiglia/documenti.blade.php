<x-famiglia :alunno="$alunno" :classe="$classe" :sezione="$sezione" :sezioni="$sezioni">
    @if ($certificati->isNotEmpty())<x-scheda titolo="Certificati">@foreach ($certificati as $c)<p><a href="{{ route('certificati.pdf', $c) }}">{{ $c->titolo }} (PDF)</a>, {{ $c->emesso_il->format('d/m/Y') }}</p>@endforeach</x-scheda>@endif
    @include('documenti.famiglia')
    <x-scheda titolo="Altri documenti">@forelse ($documenti as $d)<p>{{ $d->titolo }}: @foreach ($d->allegati as $f)<a href="{{ route('allegati.scarica', $f) }}">{{ $f->nome }}</a> @endforeach</p>@empty<p class="text-secondary mb-0">Nessun documento.</p>@endforelse</x-scheda>
    @if ($formazione)<x-scheda titolo="Formazione scuola-lavoro (ex PCTO)"><p>{{ \App\Services\ScuolaLavoro::ore($formazione['minuti']) }} ore{{ $formazione['ore'] ? ' su '.$formazione['ore'] : '' }}. <a href="{{ route('scuola-lavoro.alunno', $alunno) }}">Vedi attività e percorsi</a></p><div class="fsl-grande mb-0">@include('scuola-lavoro.barra', ['r' => $formazione])</div></x-scheda>@endif
</x-famiglia>
