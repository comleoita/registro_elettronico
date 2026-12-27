@php($u = auth()->user())
@php($ore = fn ($m) => \App\Services\ScuolaLavoro::ore($m))
<x-layout :titolo="'Scuola-lavoro (ex PCTO) di '.$alunno->nominativo" :percorso="$u->famiglia() ? [] : ($gestisce && $alunno->classe ? ['Scuola-lavoro' => route('scuola-lavoro.index'), $alunno->classe->nome => route('scuola-lavoro.classe', $alunno->classe)] : ['Studente' => route('alunni.show', $alunno)])">
    <x-slot:azioni>@if ($gestisce && $situazione)<button type="button" class="btn btn-primary btn-sm" data-modale="#ore" data-dati="{{ json_encode(['azione' => route('scuola-lavoro.alunno.ore', $alunno), 'titolo' => 'Aggiungi ore', 'campi' => ['_method' => 'POST', 'titolo' => '', 'tipo' => 'interna', 'ente' => '', 'dal' => '', 'al' => '', 'ore' => '', 'note' => '']]) }}">Aggiungi ore</button>
        @if ($situazione['triennio'])<a class="btn btn-outline-primary btn-sm" href="{{ route('scuola-lavoro.percorsi.create', [$alunno->classe, 'alunno' => $alunno->id]) }}">Nuovo percorso</a>@endif<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#monte-ore">Monte ore</button>@endif </x-slot:azioni>
    <p class="text-secondary">{{ $alunno->classe?->nome_completo }}</p>
    @if (! $situazione)<p>La formazione scuola-lavoro riguarda gli ultimi tre anni della scuola superiore.</p>@else
    <x-scheda titolo="Monte ore del triennio">
        <p class="fsl-totale"><strong>{{ $ore($situazione['minuti']) }}</strong> ore{{ $situazione['ore'] ? ' su '.$situazione['ore'] : '' }}</p>
        <div class="fsl-grande">@include('scuola-lavoro.barra', ['r' => $situazione])</div><p class="mb-0">@include('scuola-lavoro.stato', ['r' => $situazione])</p>
        @if ($situazione['obiettivo'])<p class="mt-3 mb-0">Monte ore deciso per questo studente{{ $u->famiglia() ? '' : ': '.$situazione['obiettivo']->motivo }}.</p>@endif
    </x-scheda>
    @if ($percorsi->isNotEmpty())<x-scheda titolo="Percorsi presso strutture"><x-tabella :colonne="['Percorso', 'Struttura', 'Periodo', 'Ore svolte', 'Situazione']">@foreach ($percorsi as $p)<tr><td><a href="{{ route('scuola-lavoro.percorsi.show', $p) }}">{{ $p->titolo }}</a></td><td>{{ $p->convenzione->struttura->nome }}</td><td>@giorno($p->dal) - @giorno($p->al)</td><td>{{ $ore($p->minutiConvalidati()) }} su {{ $p->ore_previste }}</td><td>{{ $p->stato }}</td></tr>@endforeach</x-tabella></x-scheda>@endif
    <x-scheda titolo="Attività e ore">
        @forelse ($alunno->formazioneLavoro->groupBy('anno') as $anno => $righe)
            <h3 class="h6">Anno {{ $anno }}@if ($c = $righe->first(fn ($f) => $f->classe)?->classe), {{ $c->nome }}@endif: {{ $ore($righe->where('nel_triennio', true)->sum('minuti')) }} ore</h3>
            <x-tabella :colonne="array_filter(['Attività', 'Tipo', 'Periodo', 'Ore', $gestisce ? '' : null], fn ($c) => $c !== null)">@foreach ($righe as $f)
                <tr><td>{{ $f->titolo }}@if ($f->ente)<small class="d-block text-secondary">{{ $f->ente }}</small>@endif @if ($f->note && ! $u->famiglia())<small class="d-block text-secondary">{{ $f->note }}</small>@endif</td><td>{{ \App\Models\FormazioneLavoro::TIPI[$f->tipo] }}</td><td>@giorno($f->dal) - @giorno($f->al)</td>
                    <td>{{ $ore($f->minuti) }}@if (! $f->nel_triennio)<small class="d-block">prima del triennio: non conta</small>@endif</td>
                    @if ($gestisce)<td>@if ($f->automatica())<small class="text-secondary">{{ $f->percorso_id ? 'Dal percorso' : 'Dall\'attività' }}, automatica</small>@else<button type="button" class="btn btn-link btn-xs p-0" data-modale="#ore" data-dati="{{ json_encode(['azione' => route('scuola-lavoro.ore.aggiorna', $f), 'titolo' => 'Correggi le ore', 'campi' => ['_method' => 'PUT', 'titolo' => $f->titolo, 'tipo' => $f->tipo, 'ente' => $f->ente, 'dal' => $f->dal->format('Y-m-d'), 'al' => $f->al->format('Y-m-d'), 'ore' => $f->ore, 'note' => $f->note]]) }}">Correggi</button> <x-azione :url="route('scuola-lavoro.ore.elimina', $f)" metodo="delete" conferma="Eliminare queste ore?" classe="btn btn-link btn-xs">Elimina</x-azione>@endif</td>@endif</tr>@endforeach</x-tabella>
        @empty<p class="mb-0 text-secondary">Nessuna attività registrata.</p>@endforelse
    </x-scheda>
    @if ($gestisce)
        <x-modale id="ore" titolo="Aggiungi ore" :azione="route('scuola-lavoro.alunno.ore', $alunno)"><input type="hidden" name="_method" value="{{ old('_method', 'POST') }}">@include('scuola-lavoro.campi-ore')</x-modale>
        <x-modale id="monte-ore" titolo="Monte ore di questo studente" :azione="route('scuola-lavoro.alunno.obiettivo', $alunno)" metodo="put">
            <p class="col-12">Di norma vale quello dell'indirizzo. Si cambia, per esempio, per chi arriva da un'altra scuola, ha studiato all'estero o ha un PEI, con la decisione del consiglio di classe.</p>
            <x-campo nome="ore" etichetta="Ore da raggiungere" tipo="number" min="1" max="1000" :valore="$situazione['obiettivo']?->ore" col="col-md-5" aiuto="Vuoto: quelle dell'indirizzo." /><x-campo nome="motivo" etichetta="Motivo" maxlength="200" :valore="$situazione['obiettivo']?->motivo" col="col-md-7" aiuto="Per esempio: consiglio di classe del 12/10. Non scrivere dati sulla salute." />
        </x-modale>
    @endif
    @endif
</x-layout>
