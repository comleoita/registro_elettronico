<x-layout titolo="Richieste">
    @if ($gestisce)<ul class="nav nav-tabs mb-4"><li class="nav-item"><a class="nav-link" href="{{ route('moduli.richieste.index', ['vista' => 'gestione']) }}">Da gestire</a></li><li class="nav-item"><a class="nav-link active" aria-current="page" href="{{ route('moduli.richieste.index', ['vista' => 'mie']) }}">Le tue richieste</a></li></ul>@endif
    @if ($moduli->isNotEmpty())<h2 class="h5">Nuova richiesta</h2>
        <div class="griglia-schede mb-5">@foreach ($moduli as $m)<a href="{{ route('moduli.richieste.create', $m) }}"><strong>{{ $m->nome }}</strong>@if ($m->istruzioni)<br><small class="text-secondary">{{ \Illuminate\Support\Str::limit(trim(html_entity_decode(strip_tags($m->istruzioni))), 110) }}</small>@endif</a>@endforeach</div>
    @endif
    <x-scheda titolo="Richieste inviate"><x-tabella :colonne="['Modulo', 'Per', 'Periodo', 'Inviata', 'Stato']" vuoto="Nessuna richiesta inviata.">
        @foreach ($richieste as $r)<tr><td><a href="{{ route('moduli.richieste.show', $r) }}">{{ $r->titolo }}</a></td><td>{{ $r->alunno?->nominativo ?? $r->classe?->nome ?? $r->autore->nominativo }}</td><td>{{ $r->periodo }}@if ($r->permesso)<br><small>{{ $r->permesso }}</small>@endif</td><td>@giorno($r->created_at)</td><td><span class="stato stato-{{ $r->esito ?? $r->stato }}">{{ $r->stato_testo }}</span></td></tr>@endforeach
    </x-tabella>{{ $richieste->links('pagine') }}</x-scheda>
</x-layout>
