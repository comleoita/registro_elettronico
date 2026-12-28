<x-layout titolo="Aule e laboratori" :percorso="modulo('orario') ? ['Orario' => route('orari')] : []">
    <x-slot:azioni><x-esporta rotta="orario.aule.esporta" /></x-slot:azioni>
    @if (modulo('orario'))@include('orario.passi')@endif <datalist id="sedi">@foreach ($sedi as $s)<option value="{{ $s }}">@endforeach</datalist>
    <x-pannello titolo="Nuovo locale" :aperto="$aule->isEmpty()"><form method="post" action="{{ route('orario.aule.store') }}">@csrf @include('orario.aula', ['a' => null])</form></x-pannello>
    @foreach ($aule->groupBy('tipo') as $tipo => $lista)<h2 class="h5 mt-4">{{ ['aula' => 'Aule', 'laboratorio' => 'Laboratori', 'palestra' => 'Palestre', 'altro' => 'Altri locali'][$tipo] ?? $tipo }}</h2>
        @foreach ($lista as $a)<details class="scheda riga-apribile"><summary>{{ $a->nome }} <small class="text-secondary">{{ collect([$a->posti ? $a->posti.' posti' : null, $a->classi_insieme > 1 ? $a->classi_insieme.' classi insieme' : null, $a->sede, $a->tipo === 'aula' ? $a->classi->pluck('nome')->join(', ') : $a->materie->pluck('nome')->join(', '), isset($ore[$a->id]) ? 'usata '.$ore[$a->id].' ore a settimana' : null, $a->attiva ? null : 'non in uso'])->filter()->join(' - ') }}</small></summary>
            <form method="post" action="{{ route('orario.aule.update', $a) }}" class="pt-4">@csrf @method('put') @include('orario.aula')</form><x-azione :url="route('orario.aule.destroy', $a)" metodo="delete" conferma="Eliminare il locale?" classe="btn btn-link btn-xs">Elimina</x-azione></details>@endforeach
    @endforeach
</x-layout>
