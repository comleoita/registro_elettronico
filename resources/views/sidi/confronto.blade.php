@use('App\Services\Sidi\Confronto')
@php
    $daCollegare = count($c['collegare']) + collect($c['diversi'])->whereNotNull('sidi')->count();
    $conGenitori = collect($c['diversi'])->filter(fn ($v) => $v['genitori'])->count();
    $creabili = collect($c['nuovi'])->whereNull('problema')->count();
    $campo = fn ($k) => $k === 'classe' ? 'Classe' : Confronto::CAMPI[$k][0];
@endphp
<x-layout titolo="Differenze con il SIDI" :percorso="['Scambio con il SIDI' => route('sidi.index'), 'Colonne' => route('sidi.elenco.colonne')]">
    <x-scheda titolo="Riepilogo"><x-slot:azioni><x-esporta rotta="sidi.elenco.differenze" /></x-slot:azioni>
        <ul class="mb-0"><li>Già a posto: {{ $c['uguali'] }}</li><li>Da collegare al codice SIDI: {{ $daCollegare }}</li><li>Con dati diversi: {{ count($c['diversi']) }}</li><li>Non ci sono nel registro: {{ count($c['nuovi']) }}</li>
            @if (! $d['solo_iscrizioni'])<li>Mancano nell'elenco del SIDI: {{ $c['assenti']->count() }}</li>@endif @if ($c['scartate'])<li>Righe non lette: {{ count($c['scartate']) }}</li>@endif</ul>
    </x-scheda>
    <form method="post" action="{{ route('sidi.elenco.applica') }}" data-conferma="Portare nel registro le scelte fatte?">@csrf
        <x-scheda titolo="Che cosa portare nel registro"><div class="row">
            <x-spunta nome="collega" etichetta="Salva i codici SIDI" valore="1" col="col-12 mb-3" />
            <x-spunta nome="completa" etichetta="Riempi i dati che nel registro sono vuoti" valore="1" col="col-12 mb-3" />
            @if ($conGenitori)<x-spunta nome="genitori" etichetta="Aggiungi i genitori che mancano ({{ $conGenitori }} studenti)" col="col-12 mb-3" />@endif
            @if ($c['diversi'])<x-spunta nome="sostituisci_tutti" etichetta="Sostituisci tutti i dati diversi con quelli del SIDI" col="col-12 mb-3" aiuto="Oppure scegli gli studenti uno per uno qui sotto. La classe non cambia mai da qui." />@endif
            @if ($creabili)<x-spunta nome="nuovi_tutti" etichetta="Crea tutti gli studenti nuovi" col="col-12 mb-3" />@endif
        </div></x-scheda>
        @if ($c['diversi'])<x-scheda titolo="Dati diversi"><x-tabella :colonne="['Usa il SIDI', 'Studente', 'Nel registro', 'Sul SIDI']">
            @foreach ($c['diversi'] as $v)@php($righe = max(1, count($v['differenze'])))@foreach ($v['differenze'] ?: ['' => null] as $k => $x)<tr>
                @if ($loop->first)<td rowspan="{{ $righe }}">@if (array_diff(array_keys($v['differenze']), ['classe']))<div class="form-check mt-0"><input type="checkbox" name="sostituisci[]" value="{{ $v['n'] }}" id="s-{{ $v['n'] }}"><label for="s-{{ $v['n'] }}"><span class="visually-hidden">Usa i dati del SIDI per {{ $v['alunno']->nominativo }}</span></label></div>@endif</td>
                    <td rowspan="{{ $righe }}"><a href="{{ route('alunni.show', $v['alunno']) }}">{{ $v['alunno']->nominativo }}</a><br><small>{{ $v['alunno']->classe?->nome }}</small>@if ($v['genitori'])<br><small>genitori da aggiungere: {{ count($v['genitori']) }}</small>@endif</td>@endif
                @if ($x)<td><small class="text-secondary">{{ $campo($k) }}</small><br>{{ $x['registro'] ?: 'vuoto' }}</td><td><br>{{ $x['sidi'] }}</td>@else<td></td><td></td>@endif</tr>@endforeach @endforeach
        </x-tabella></x-scheda>@endif
        @if ($c['nuovi'])<x-scheda titolo="Non ci sono nel registro"><x-tabella :colonne="['Crea', 'Studente', 'Codice fiscale', 'Classe']">
            @foreach ($c['nuovi'] as $v)<tr><td>@if (! $v['problema'])<div class="form-check mt-0"><input type="checkbox" name="nuovi[]" value="{{ $v['n'] }}" id="n-{{ $v['n'] }}"><label for="n-{{ $v['n'] }}"><span class="visually-hidden">Crea {{ $v['dati']['cognome'] }} {{ $v['dati']['nome'] }}</span></label></div>@endif</td>
                <td>{{ $v['dati']['cognome'] }} {{ $v['dati']['nome'] }}</td><td><span class="fiscale">{{ $v['dati']['codice_fiscale'] ?? '' }}</span>@if ($v['problema'])<br><small class="text-danger">{{ $v['problema'] }}</small>@endif</td>
                <td>{{ $v['classe']?->nome ?? 'da assegnare' }}</td></tr>@endforeach
        </x-tabella></x-scheda>@endif
        <p><button class="btn btn-primary">Applica</button></p>
    </form>
    @if ($c['assenti']->isNotEmpty())<x-scheda titolo="Mancano nell'elenco del SIDI"><p class="small text-secondary">Forse sono da iscrivere sul portale, oppure qui manca la data di uscita.</p>
        <x-tabella :colonne="['Studente', 'Classe', 'Codice fiscale']">@foreach ($c['assenti'] as $a)<tr><td><a href="{{ route('alunni.show', $a) }}">{{ $a->nominativo }}</a></td><td>{{ $a->classe?->nome }}</td><td><span class="fiscale">{{ $a->codice_fiscale }}</span></td></tr>@endforeach</x-tabella></x-scheda>@endif
    @if ($c['scartate'])<x-scheda titolo="Righe non lette"><x-tabella :colonne="['Riga', 'Studente', 'Perché']">@foreach ($c['scartate'] as $s)<tr><td>{{ $s['riga'] }}</td><td>{{ $s['nome'] }}</td><td>{{ $s['perche'] }}</td></tr>@endforeach</x-tabella></x-scheda>@endif
    <x-azione :url="route('sidi.elenco.annulla')" metodo="delete" conferma="Eliminare l'elenco senza cambiare nulla?" classe="btn btn-link btn-xs">Annulla ed elimina il file</x-azione>
</x-layout>
