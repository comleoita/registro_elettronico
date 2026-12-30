<x-layout :titolo="'Quadro voti '.$classe->nome" :percorso="['Voti' => route('voti.index')]">
    @include('voti.periodi')
    <p><a class="btn btn-outline-primary btn-sm" href="{{ route('prospetti.index', $classe) }}">Stampa pagelline e assenze</a></p>
    <p>Media dei voti registrati nel periodo. Per vedere i singoli voti apri una materia.{{ $classe->articolata() ? ' Il trattino indica una materia che lo studente non segue.' : '' }}</p>
    <div class="d-flex flex-wrap gap-2 mb-4">@foreach ($cattedre as $c)<a class="btn btn-outline-primary btn-xs" href="{{ route('voti.show', [$c, 'periodo' => $periodo->id]) }}">{{ $c->materia_gruppo }} <small>({{ $c->docente->cognome }})</small></a>@endforeach</div>
    <x-tabella :colonne="array_merge(['Studente'], $materie->pluck('sigla')->all(), ['Insuff.'])" class="tabellone" vuoto="Nessuno studente iscritto.">
        @foreach ($alunni as $a)
            <tr><td><a href="{{ route('alunni.show', $a) }}">{{ $a->nominativo }}</a>@if ($gr = $classe->gruppoDi($a)) <small class="text-secondary">{{ $gr->nome }}</small>@endif</td>@foreach ($materie as $m)@php($x = $medie[$a->id][$m->id] ?? null)<td @class(['insufficiente' => $x !== null && $x < 6]) title="{{ $m->nome }}">{{ $x === null && ! $classe->segue($a, $m) ? '-' : \App\Support\Valutazione::numero($x, 1) }}</td>@endforeach<td>{{ collect($medie[$a->id] ?? [])->filter(fn ($x) => $x !== null && $x < 6)->count() }}</td></tr>
        @endforeach
    </x-tabella>
</x-layout>
