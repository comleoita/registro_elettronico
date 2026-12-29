@php($u = auth()->user())
@use('App\Models\Erasmus\Progetto')
<x-layout titolo="Erasmus ed eTwinning" :percorso="['Attività' => route('attivita.index')]">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('erasmus.mie') }}">Le mie candidature</a>
        @can('vede-erasmus')<a class="btn btn-outline-primary btn-sm" href="{{ route('erasmus.etwinning.index') }}">eTwinning</a><a class="btn btn-outline-primary btn-sm" href="{{ route('erasmus.importi') }}">Importi europei</a>@endcan
        @can('gestisce-erasmus')<a class="btn btn-primary btn-sm" href="{{ route('erasmus.progetti.create') }}">Nuovo progetto</a>@endcan </x-slot:azioni>
    @if ($u->dirigenza())<p>Referenti Erasmus: {{ \App\Models\Incarico::attivi()->where('tipo', 'erasmus')->with('user')->get()->pluck('user.nominativo')->filter()->join(', ') ?: 'da nominare' }}. <a href="{{ route('incarichi.create', ['tipo' => 'erasmus']) }}">Nomina</a></p>@endif
    <div class="numeri"><div><strong>{{ $progetti->where('stato', 'attivo')->count() }}</strong>Progetti in corso</div><div><strong>{{ $mobilita->count() }}</strong>Mobilità in arrivo</div><div><strong>{{ $avvisi->count() }}</strong>Selezioni da concludere</div><div><strong>{{ $fuori }}</strong>Persone all'estero oggi</div></div>
    @if ($scadenze->isNotEmpty())<x-scheda titolo="Prossime scadenze"><x-tabella :colonne="['Entro', 'Che cosa', 'Progetto', 'Se ne occupa']">
        @foreach ($scadenze as $s)<tr><td>@giorno($s->scade_il)@if (in_array($s->stato, ['scaduta', 'vicina'], true)) <span class="stato stato-era-{{ $s->stato }}">{{ $s->stato === 'scaduta' ? 'Scaduta' : 'Vicina' }}</span>@endif</td><td>{{ $s->titolo }}</td><td><a href="{{ route('erasmus.progetti.show', $s->progetto) }}">{{ $s->progetto->titolo }}</a></td><td>{{ $s->responsabile?->nominativo }}</td></tr>@endforeach
    </x-tabella></x-scheda>@endif
    <x-scheda titolo="Progetti"><x-tabella :colonne="['Progetto', 'Tipo', 'Periodo', 'Mobilità', 'Stato']" vuoto="Nessun progetto. Il referente Erasmus o la dirigenza possono creare il primo.">
        @foreach ($progetti as $p)<tr><td><a href="{{ route('erasmus.progetti.show', $p) }}"><strong>{{ $p->titolo }}</strong></a>@if ($p->codice)<small class="d-block text-secondary">{{ $p->codice }}</small>@endif</td><td>{{ Progetto::TIPI[$p->tipo] }}</td><td>{{ $p->periodo ?? 'da definire' }}</td><td>{{ $p->etwinning() ? '-' : $p->mobilita_count }}</td><td><span class="stato stato-era-{{ $p->stato }}">{{ Progetto::STATI[$p->stato] }}</span></td></tr>@endforeach
    </x-tabella></x-scheda>
    @if ($avvisi->isNotEmpty())<x-scheda titolo="Selezioni"><x-tabella :colonne="['Avviso', 'Progetto', 'Scade', 'Candidature', 'Stato']">
        @foreach ($avvisi as $a)<tr><td><a href="{{ route('erasmus.avvisi.show', $a) }}">{{ $a->titolo }}</a></td><td>{{ $a->progetto->titolo }}</td><td>@giorno($a->scade_il)</td><td>{{ $a->candidature_count }} per {{ $a->posti }} posti</td><td><span class="stato stato-era-{{ $a->stato }}">{{ $a::STATI[$a->stato] }}</span></td></tr>@endforeach
    </x-tabella></x-scheda>@endif
    @if ($mobilita->isNotEmpty())<x-scheda titolo="Mobilità in arrivo">@include('erasmus.mobilita.tabella', ['conto' => null])</x-scheda>@endif
</x-layout>
