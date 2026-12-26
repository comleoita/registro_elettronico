@php
    $i = $gruppo?->indirizzoStudio ?? $classe->indirizzoStudio;
    $quadro = ($gruppo ?? $classe)->quadroOrario();
    $tutte = $gruppo ? $classe->cattedre->whereIn('gruppo_id', [null, $gruppo->id]) : $classe->cattedre;
    $nomi = $quadro->pluck('materia')->all();
    $fuori = $tutte->filter(fn ($c) => ! in_array($c->materia->nome, $nomi, true) && ! in_array($c->materia->tipo, ['civica', 'sostegno', 'alternativa', 'studio'], true) && $c->tipo !== 'potenziamento');
    $extra = $tutte->filter(fn ($c) => ! in_array($c->materia->nome, $nomi, true))->diff($fuori);
@endphp
<p>Quadro orario di {{ $classe->anno }}ª: {{ $i->nome }}, {{ $i->oreAnno($classe->anno) }} ore settimanali.@if ($gestione) <a href="{{ route('indirizzi.show', $i) }}">Vedi tutti gli anni</a>@endif</p>
@if ($i->daVerificare($classe->anno))<div class="alert alert-warning">Le ore di questo quadro vanno verificate sull'allegato ministeriale.</div>@endif
<x-tabella :colonne="['Materia', 'Ore', 'Classi di concorso ammesse', 'Docente', 'Classe del docente', 'Supplente']">
    @foreach ($quadro as $q)
        @php($cattedre = $tutte->filter(fn ($c) => $c->materia->nome === $q->materia))
        <tr><td>{{ $q->materia }}</td><td>{{ $q->ore($classe->anno) === '?' ? '' : $q->ore($classe->anno) }}</td><td>{{ implode(', ', $q->codici()) }}</td>
            <td>@forelse ($cattedre as $c)<div>{{ $c->docente->nominativo }} <small class="text-secondary">{{ $c->ore_settimanali }} h{{ $c->tipo === 'compresenza' ? ', compresenza' : '' }}{{ $gruppo && ! $c->gruppo_id ? ', tutta la classe' : '' }}</small></div>@empty<span class="text-secondary">{{ str_starts_with($q->ore($classe->anno), '0-') ? 'Materia a scelta' : 'Da assegnare' }}</span>@endforelse</td>
            <td>@foreach ($cattedre as $c)<div @class(['insufficiente' => $c->classeConcorso && ! in_array($c->classeConcorso->codice, $c->tipo === 'compresenza' ? $i->codiciCompresenza() : $q->codici(), true)])>{{ $c->classeConcorso?->codice ?? '-' }}</div>@endforeach</td>
            <td>@foreach ($cattedre as $c)@foreach ($c->sostituzioni as $s){{ $s->supplente->nominativo }} (@giorno($s->dal) - @giorno($s->al)) @endforeach @endforeach</td></tr>
    @endforeach
    @foreach ($extra as $c)<tr><td>{{ $c->materia->nome }}</td><td></td><td></td><td>{{ $c->docente->nominativo }} <small class="text-secondary">{{ $c->ore_settimanali }} h</small></td><td>{{ $c->classeConcorso?->codice }}</td><td></td></tr>@endforeach
</x-tabella>
@if ($fuori->isNotEmpty())<div class="alert alert-warning mb-0">Cattedre su materie non previste in {{ $classe->anno }}ª: @foreach ($fuori as $c){{ $c->materia->nome }} ({{ $c->docente->nominativo }}){{ $loop->last ? '.' : ', ' }}@endforeach</div>@endif
