<x-layout titolo="Assenze e supplenze">
    @if (auth()->user()->dirigenza() && modulo('sostituzioni'))<x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('sostituzioni.index', ['data' => $data->format('Y-m-d')]) }}">Vai alle sostituzioni</a></x-slot:azioni> @endif
    <form class="row"><x-campo nome="data" etichetta="Giorno" tipo="date" :valore="$data" col="col-md-4" data-invia /></form>
    <x-scheda titolo="Docenti assenti">
        <x-tabella :colonne="['Docente', 'Dal', 'Al', 'Ore', 'Motivo', '']" vuoto="Nessun docente assente in questo giorno.">
            @foreach ($assenti as $a)<tr><td>{{ $a->docente->nominativo }}</td><td>@giorno($a->dal)</td><td>@giorno($a->al)</td><td>{{ $a->ore }}</td><td>{{ etichetta('motivi_assenza_docente', $a->motivo) }}@if ($a->richiesta && $a->richiesta->visibileA(auth()->user()))<br><a class="small" href="{{ route('moduli.richieste.show', $a->richiesta) }}">Richiesta n. {{ $a->richiesta_id }}</a>@endif @if ($a->autorizzazione)<br><a class="small" href="{{ route('moduli.autorizzazioni.show', $a->autorizzazione) }}">{{ $a->autorizzazione->titolo }}</a>@endif</td><td><x-azione :url="route('supplenze.eliminaAssenza', $a)" metodo="delete" conferma="Eliminare l'assenza?" classe="btn btn-link btn-xs">Elimina</x-azione></td></tr>@endforeach
        </x-tabella>
        <details><summary>Registra un'assenza</summary><form method="post" action="{{ route('supplenze.assenza') }}" class="pt-4">@csrf<div class="row">
            <x-scelta nome="docente_id" etichetta="Docente" :opzioni="$tutti->pluck('nominativo', 'id')" col="col-md-4" /><x-scelta nome="motivo" etichetta="Motivo" :opzioni="config('registro.motivi_assenza_docente')" col="col-md-3" /><x-campo nome="dal" etichetta="Dal" tipo="date" :valore="$data" col="col-md-2" required /><x-campo nome="al" etichetta="Al" tipo="date" :valore="$data" col="col-md-3" required /><x-scelta nome="ora_da" etichetta="Dalla" :opzioni="$ore" vuoto="Tutto il giorno" col="col-6 col-md-3" /><x-scelta nome="ora_a" etichetta="Alla" :opzioni="$ore" vuoto="Solo quell'ora" col="col-6 col-md-3" />
        </div><button class="btn btn-primary btn-sm">Registra</button></form></details>
    </x-scheda>
    <x-scheda titolo="Supplenze su cattedra">
        <p>Per le assenze lunghe: il supplente riceve tutte le classi del titolare (registro, voti, compiti, scrutini) solo nelle date indicate.</p>
        <x-tabella :colonne="['Titolare', 'Supplente', 'Classe e materia', 'Dal', 'Al', '']" vuoto="Nessuna supplenza in corso o futura.">
            @foreach ($lunghe as $s)<tr><td>{{ $s->cattedra->docente->nominativo }}</td><td>{{ $s->supplente->nominativo }}</td><td>{{ $s->cattedra->classe->nome }} {{ $s->cattedra->materia->nome }}</td><td>@giorno($s->dal)</td><td>@giorno($s->al)</td><td><x-azione :url="route('supplenze.eliminaCattedra', $s)" metodo="delete" conferma="Eliminare la supplenza?" classe="btn btn-link btn-xs">Elimina</x-azione></td></tr>@endforeach
        </x-tabella>
        <details><summary>Registra una supplenza su cattedra</summary><form method="post" action="{{ route('supplenze.cattedra') }}" class="pt-4">@csrf<div class="row">
            <x-scelta nome="titolare_id" etichetta="Titolare" :opzioni="$tutti->pluck('nominativo', 'id')" col="col-md-4" /><x-scelta nome="supplente_id" etichetta="Supplente" :opzioni="$tutti->pluck('nominativo', 'id')" col="col-md-4" /><x-campo nome="dal" etichetta="Dal" tipo="date" :valore="$data" col="col-md-2" required /><x-campo nome="al" etichetta="Al" tipo="date" col="col-md-2" required />
        </div><button class="btn btn-primary btn-sm">Registra</button></form></details>
    </x-scheda>
</x-layout>
