<x-layout titolo="Mensa">
    <x-slot:azioni>@can('gestisce-mensa')<a class="btn btn-outline-primary btn-sm" href="{{ route('mensa.iscritti') }}">Iscritti</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('mensa.diete.index') }}">Diete{{ $richieste ? " ($richieste)" : '' }}</a> <a class="btn btn-primary btn-sm" href="{{ route('mensa.cucina', ['data' => $data->format('Y-m-d')]) }}">Foglio cucina</a>@endcan @can('dirigenza')<a class="btn btn-outline-primary btn-sm" href="{{ route('incarichi.index', ['tipo' => 'mensa']) }}">Addetti</a>@endcan <a class="btn btn-outline-primary btn-sm" href="{{ route('mensa.menu') }}">Menu</a> </x-slot:azioni>
    <form class="row align-items-end"><x-campo nome="data" etichetta="Giorno" tipo="date" :valore="$data" col="col-8 col-md-3" data-invia /><div class="col-4 col-md-2 mb-4"><button class="btn btn-outline-primary btn-sm">Vai</button></div></form>
    @if (! $scuola)
        <p>Il {{ $data->format('d/m/Y') }} non è un giorno di scuola.</p>
    @else
        <p class="text-secondary">@if ($aperto) Le presenze si confermano entro le {{ $limite }} del giorno. @else Dopo le {{ $limite }} del giorno le corregge solo chi gestisce la mensa. @endif</p>
        <x-scheda titolo="Classi">
            <x-tabella :colonne="['Classe', 'Iscritti oggi', 'A pasto', 'Stato']" vuoto="Nessun alunno iscritto alla mensa in questo giorno.">
                @foreach ($righe as $r)
                    <tr><td><a href="{{ route('mensa.classe', [$r->classe, 'data' => $data->format('Y-m-d')]) }}">{{ $r->classe->nome }}</a></td><td>{{ $r->iscritti }}</td><td>{{ $r->pasti ?? $r->attesi }}</td>
                        <td>@if ($r->pasti === null)<span class="stato mensa-attesa">Da confermare</span>@else<span class="stato mensa-ok">Confermata</span>@endif</td></tr>
                @endforeach
            </x-tabella>
        </x-scheda>
    @endif
</x-layout>
