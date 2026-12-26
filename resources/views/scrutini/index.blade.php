<x-layout titolo="Scrutini">
    @if ($cattedre->isNotEmpty())
        <x-scheda titolo="Proposte di voto"><x-tabella :colonne="array_merge(['Classe', 'Materia'], $periodi->pluck('nome')->all())">
            @foreach ($cattedre as $c)<tr><td>{{ $c->classe->nome }}</td><td>{{ $c->materia_gruppo }}</td>@foreach ($periodi as $p)<td><a href="{{ route('scrutini.proposte', [$c, $p]) }}">{{ $scrutini->get("{$c->classe_id}-{$p->id}")?->chiuso() ? 'Vedi' : 'Compila' }}</a></td>@endforeach</tr>@endforeach
        </x-tabella></x-scheda>
    @endif
    <x-scheda titolo="Tabelloni dei Consigli di classe"><x-tabella :colonne="array_merge(['Classe', 'Coordinatore'], $periodi->pluck('nome')->all())" vuoto="Nessuna classe.">
        @foreach ($classi as $c)<tr><td>{{ $c->nome_completo }}</td><td>{{ $c->coordinatore?->nominativo ?? 'da nominare' }}</td>@foreach ($periodi as $p)@php($s = $scrutini->get("{$c->id}-{$p->id}"))<td><a href="{{ route('scrutini.apri', [$c, $p]) }}">Apri</a> <small class="text-secondary">{{ ! $s ? 'da iniziare' : ($s->pubblicato_il ? 'pubblicato' : ($s->chiuso() ? 'chiuso' : 'in corso')) }}</small></td>@endforeach</tr>@endforeach
    </x-tabella></x-scheda>
</x-layout>
