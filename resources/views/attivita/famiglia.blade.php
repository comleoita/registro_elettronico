<x-layout titolo="Attività extrascolastiche">
    @foreach ($alunni as $r)
        @if (count($alunni) > 1)<h2 class="h4">{{ $r['alunno']->nominativo }}</h2>@endif
        @if ($r['attestati']->isNotEmpty())<x-scheda titolo="Attestati"><x-tabella :colonne="['Attività', 'Anno', 'Emesso il', '']">@foreach ($r['attestati'] as $x)<tr><td>{{ $x->attivita->titolo }}</td><td>{{ $x->annoScolastico->nome }}</td><td>{{ $x->emesso_il->format('d/m/Y') }}</td><td><a href="{{ route('attivita.attestato', $x) }}">Scarica</a></td></tr>@endforeach</x-tabella></x-scheda>@endif
        @forelse ($r['attivita'] as $a)
            @php($io = $a->alunni->firstWhere('id', $r['alunno']->id))
            @php($f = $a->frequenze()[$io->id])
            <x-scheda :titolo="$a->titolo"><p>{{ $a->dal->format('d/m/Y') }} - {{ $a->al->format('d/m/Y') }}, {{ $a->referente->nominativo }}{{ $a->luogo ? ', '.$a->luogo : '' }}.@if ($f['totale']) Frequenza: {{ \App\Http\Controllers\AttivitaController::ore($f['frequentati']) }} ore su {{ \App\Http\Controllers\AttivitaController::ore($f['totale']) }} ({{ str_replace('.', ',', $f['percentuale']) }}%).@endif</p>@if ($a->descrizione)<div class="testo-formattato mb-3">{!! $a->descrizione !!}</div>@endif
                <x-tabella :colonne="['Data', 'Orario', 'Aula', 'Argomento', 'Presenza']" vuoto="Nessun incontro in calendario.">@foreach ($a->incontri->filter(fn ($i) => $i->riguarda($io)) as $i)@php($m = $i->presenze->firstWhere('alunno_id', $io->id)?->minuti ?? 0)<tr><td>@giorno($i->data)</td><td>{{ $i->inizio }} - {{ $i->fine }}</td><td>{{ $i->aula?->nome }}</td><td>{{ $i->argomento }}</td><td>{{ $i->registrato_il ? ($m ? 'Presente'.($m < $i->minuti ? " ($m minuti)" : '') : 'Assente') : '' }}</td></tr>@endforeach</x-tabella></x-scheda>
        @empty<p>Nessuna attività quest'anno.</p>@endforelse
    @endforeach
</x-layout>
