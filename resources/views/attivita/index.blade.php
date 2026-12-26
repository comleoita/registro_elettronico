<x-layout titolo="Attività extrascolastiche">
    @can('gestione')<x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('attivita.create') }}">Nuova attività</a></x-slot:azioni> @endcan
    <x-scheda titolo="Attività"><x-tabella :colonne="['Attività', 'Periodo', 'Docenti', 'Studenti', 'Incontri', 'Stato']" vuoto="Nessuna attività.">
        @foreach ($attivita as $a)<tr><td><a href="{{ route('attivita.show', $a) }}">{{ $a->titolo }}</a>@if ($a->categoria)<br><small>{{ $a->categoria }}</small>@endif</td><td>{{ $a->dal->format('d/m/Y') }} - {{ $a->al->format('d/m/Y') }}</td><td>{{ $a->referente->nominativo }}@if ($a->docenti->isNotEmpty()), {{ $a->docenti->pluck('nominativo')->join(', ') }}@endif</td><td>{{ $a->alunni_count }}</td><td>{{ $a->incontri_count }}</td><td>{{ $a->conclusa_il ? 'Conclusa' : 'In corso' }}</td></tr>@endforeach
    </x-tabella></x-scheda>
    @if ($attestati->isNotEmpty())<x-scheda :titolo="auth()->user()->dirigente() ? 'Attestati emessi' : 'Attestati degli studenti delle classi che coordini'"><x-tabella :colonne="['N.', 'Studente', 'Classe', 'Attività', 'Ore', '']">
        @foreach ($attestati as $x)<tr><td>{{ $x->numero }}</td><td>{{ $x->alunno->nominativo }}</td><td>{{ $x->alunno->classe?->nome }}</td><td>{{ $x->attivita->titolo }}</td><td>{{ \App\Http\Controllers\AttivitaController::ore((int) round($x->ore * 60)) }}</td><td><a href="{{ route('attivita.attestato', $x) }}">Scarica</a></td></tr>@endforeach
    </x-tabella></x-scheda>@endif
</x-layout>
