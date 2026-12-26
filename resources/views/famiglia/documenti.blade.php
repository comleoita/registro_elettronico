<x-famiglia :alunno="$alunno" :classe="$classe" :sezione="$sezione" :sezioni="$sezioni">
    <x-scheda titolo="Documenti di valutazione">@forelse ($scrutini as $s)<p><a href="{{ route('scrutini.pagella', [$s, $alunno]) }}">{{ $s->periodo->nome }} (PDF)</a></p>@empty<p class="text-secondary mb-0">Nessun documento pubblicato.</p>@endforelse</x-scheda>
    @if ($archiviati->isNotEmpty())<x-scheda titolo="Pagelle degli anni passati">@foreach ($archiviati as $r)<p><a href="{{ route('archivio.scarica', $r) }}">Anno {{ $r->annoScolastico->nome }} (PDF)</a></p>@endforeach</x-scheda>@endif
    @include('documenti.famiglia')
    <x-scheda titolo="Altri documenti">@forelse ($documenti as $d)<p>{{ $d->titolo }}: @foreach ($d->allegati as $f)<a href="{{ route('allegati.scarica', $f) }}">{{ $f->nome }}</a> @endforeach</p>@empty<p class="text-secondary mb-0">Nessun documento.</p>@endforelse</x-scheda>
    <x-scheda titolo="Formazione scuola-lavoro (ex PCTO)"><x-tabella :colonne="['Attività', 'Periodo', 'Ore']" vuoto="Nessuna attività.">@foreach ($formazione as $f)<tr><td>{{ $f->titolo }} {{ $f->ente }}</td><td>@giorno($f->dal) - @giorno($f->al)</td><td>{{ $f->ore }}</td></tr>@endforeach</x-tabella><p class="mb-0">Totale: <strong>{{ $formazione->sum('ore') }}</strong> ore.</p></x-scheda>
</x-famiglia>
