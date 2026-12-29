@php($p = $tutti[$quale])
<x-layout titolo="Prospetti per il SIDI" :percorso="['Scambio con il SIDI' => route('sidi.index')]">
    <x-scheda titolo="Che cosa ti serve"><form method="get"><div class="row">
        <x-scelta nome="quale" etichetta="Prospetto" :opzioni="array_map(fn ($x) => $x[0], $tutti)" :valore="$quale" col="col-md-5" />
        <x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->pluck('nome', 'id')" :valore="$scelte->count() === 1 ? $scelte->first()->id : null" :vuoto="$p[3] ? 'Scegli' : 'Tutte'" col="col-md-3" />
        @if ($p[4])<x-campo nome="mese" etichetta="Mese" tipo="month" :valore="$mese->format('Y-m')" col="col-md-4" />@endif
    </div><button class="btn btn-outline-primary btn-sm">Mostra</button></form></x-scheda>
    <x-scheda :titolo="$tabella ? \Illuminate\Support\Str::after($tabella[0], 'SIDI: ') : $p[0]">
        @if ($tabella)<x-slot:azioni><x-esporta rotta="sidi.prospetti.scarica" :parametri="['prospetto' => $quale]" /></x-slot:azioni> @endif
        <p>{{ $p[1] }}</p>
        @if (! $tabella)<p class="mb-0">Scegli una classe.</p>@else
        @php($righe = collect($tabella[2]))
        <x-tabella :colonne="$tabella[1]" :vuoto="in_array($quale, ['voti', 'esiti']) ? 'Lo scrutinio finale non è ancora chiuso.' : 'Non c\'è niente da mostrare.'">@foreach ($righe->take(200) as $r)<tr>@foreach ($r as $v)<td>{{ $v }}</td>@endforeach</tr>@endforeach</x-tabella>
        @if ($righe->count() > 200)<p class="small text-secondary mb-0">Qui vedi le prime 200 righe su {{ $righe->count() }}: nel file ci sono tutte.</p>@endif @endif
    </x-scheda>
</x-layout>
