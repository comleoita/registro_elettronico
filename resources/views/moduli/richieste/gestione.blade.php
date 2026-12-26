@php($u = auth()->user())
<x-layout titolo="Richieste da gestire">
    <x-slot:azioni>@if ($u->gestione())<a class="btn btn-outline-primary btn-sm" href="{{ route('moduli.tipi.index') }}">Tipi di modulo</a>@endif <x-esporta rotta="moduli.richieste.esporta" /></x-slot:azioni>
    @if ($u->insegnante())<ul class="nav nav-tabs mb-4"><li class="nav-item"><a class="nav-link active" aria-current="page" href="{{ route('moduli.richieste.index', ['vista' => 'gestione']) }}">Da gestire</a></li><li class="nav-item"><a class="nav-link" href="{{ route('moduli.richieste.index', ['vista' => 'mie']) }}">Le tue richieste</a></li></ul>@endif
    <form class="row align-items-end"><input type="hidden" name="vista" value="gestione">
        <x-campo nome="q" etichetta="Nome" :valore="request('q')" col="col-md-2" />
        <x-scelta nome="stato" etichetta="Stato" :opzioni="\App\Models\Richiesta::STATI + ['tutte' => 'Tutte']" :valore="$stato" col="col-6 col-md-2" data-invia />
        <x-scelta nome="modulo" etichetta="Modulo" :opzioni="$moduli" :valore="request('modulo')" vuoto="Tutti" col="col-6 col-md-2" data-invia />
        <x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->mapWithKeys(fn ($c) => [$c->id => $c->nome])" :valore="request('classe')" vuoto="Tutte" col="col-6 col-md-2" data-invia />
        <x-campo nome="giorno" etichetta="Valide il" tipo="date" :valore="request('giorno')" col="col-6 col-md-2" />
        <div class="col-md-2 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div>
    </form>
    <form method="post" id="insieme" action="{{ route('moduli.richieste.insieme') }}">@csrf</form>
    <div data-gruppo-caselle><x-tabella :colonne="['Scegli', 'N.', 'Modulo', 'Studente o mittente', 'Classe', 'Periodo', 'Stato']" vuoto="Nessuna richiesta con questi filtri.">
        @foreach ($richieste as $r)<tr><td>@if ($r->stato !== 'archiviata')<input type="checkbox" form="insieme" name="richieste[]" value="{{ $r->id }}" aria-label="Scegli la richiesta {{ $r->id }}">@endif</td><td>{{ $r->id }}</td><td><a href="{{ route('moduli.richieste.show', $r) }}">{{ $r->titolo }}</a>@if ($r->allegati_count)<br><small class="text-secondary">Con allegati</small>@endif</td>
            <td>{{ $r->alunno?->nominativo ?? $r->autore->nominativo }}@if ($r->alunno)<br><small class="text-secondary">da {{ $r->autore->nominativo }}, @giorno($r->created_at)</small>@else<br><small class="text-secondary">@giorno($r->created_at)</small>@endif</td><td>{{ $r->classe?->nome }}</td><td>{{ $r->periodo }}@if ($r->permesso)<br><small>{{ $r->permesso }}</small>@endif</td><td><span class="stato stato-{{ $r->esito ?? $r->stato }}">{{ $r->stato_testo }}</span></td></tr>@endforeach
    </x-tabella>
    @if ($richieste->isNotEmpty() && $stato !== 'archiviata')<div class="d-flex flex-wrap gap-2 mb-4"><button type="button" class="btn btn-outline-primary btn-sm" data-tutti>Seleziona tutte</button>@if (in_array($stato, ['inviata', 'tutte'], true))<button class="btn btn-primary btn-sm" form="insieme" name="azione" value="accolta">Accogli le scelte</button>@endif<button class="btn btn-outline-primary btn-sm" form="insieme" name="azione" value="archiviata">Archivia le scelte</button></div>@endif</div>
    {{ $richieste->links('pagine') }}
</x-layout>
