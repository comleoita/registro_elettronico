@php($ore = fn ($m) => \App\Services\ScuolaLavoro::ore($m))
<x-layout :titolo="'Scuola-lavoro, '.$classe->nome" :percorso="['Scuola-lavoro (ex PCTO)' => route('scuola-lavoro.index')]">
    <x-slot:azioni>@if ($corrente && $righe->isNotEmpty())<button type="button" class="btn btn-primary btn-sm" data-modale="#ore-classe">Aggiungi ore</button><a class="btn btn-outline-primary btn-sm" href="{{ route('scuola-lavoro.percorsi.create', $classe) }}">Nuovo percorso</a>@endif <x-esporta rotta="scuola-lavoro.classe.esporta" :parametri="['classe' => $classe->id]" /></x-slot:azioni>
    <p>{{ $classe->indirizzo }}, anno scolastico {{ $classe->annoScolastico->nome }}. Coordinatore: {{ $classe->coordinatore?->nominativo ?? 'da nominare' }}. Referenti: {{ $referenti->join(', ') ?: 'nessuno' }}.@can('dirigenza') <a href="{{ route('incarichi.create', ['tipo' => 'fsl_classe', 'classe' => $classe->id]) }}">Nomina</a>@endcan</p>
    <div class="numeri"><div><strong>{{ $righe->pluck('ore')->filter()->unique()->sort()->join(' / ') ?: '?' }}</strong>Ore da raggiungere nel triennio</div><div><strong>{{ $righe->where('stato', 'completo')->count() }}/{{ $righe->count() }}</strong>Studenti con il monte ore completo</div><div><strong>{{ $righe->where('stato', 'indietro')->count() }}</strong>Studenti indietro</div></div>
    <x-scheda titolo="Studenti">
        <x-tabella class="fsl-classe" :colonne="['Studente', ...$anni->all(), 'Ore', 'Monte ore', 'Percentuale', 'Situazione']" vuoto="Nessuno studente iscritto.">
            @foreach ($righe as $r)
                <tr><td><a href="{{ route('scuola-lavoro.alunno', $r['alunno']) }}">{{ $r['alunno']->nominativo }}</a>@if ($r['gruppo'])<small class="d-block text-secondary">{{ $r['gruppo'] }}</small>@endif</td>
                    @foreach ($anni as $a)<td>{{ isset($r['anni'][$a]) ? $ore($r['anni'][$a]) : '-' }}</td>@endforeach
                    <td><strong>{{ $ore($r['minuti']) }}</strong></td><td>{{ $r['ore'] }}@if ($r['personale'])<small class="d-block">personale</small>@endif</td><td>@include('scuola-lavoro.barra')</td><td>@include('scuola-lavoro.stato')</td></tr>
            @endforeach
        </x-tabella>
        <p class="small text-secondary mb-0">È indietro chi non ha un terzo delle ore per ogni anno già concluso: 33% in quarta, 66% in quinta.</p>
    </x-scheda>
    @if ($percorsi->isNotEmpty())<x-scheda titolo="Percorsi aperti"><x-tabella :colonne="['Studente', 'Percorso', 'Periodo', 'Situazione']">@foreach ($percorsi as $p)<tr><td>{{ $p->alunno->nominativo }}</td><td><a href="{{ route('scuola-lavoro.percorsi.show', $p) }}">{{ $p->titolo }}</a><small class="d-block text-secondary">{{ $p->convenzione->struttura->nome }}</small></td><td>@giorno($p->dal) - @giorno($p->al)</td><td>{{ $p->stato }}</td></tr>@endforeach</x-tabella></x-scheda>@endif
    @if ($corrente && $righe->isNotEmpty())
        <x-modale id="ore-classe" titolo="Aggiungi ore a più studenti" :azione="route('scuola-lavoro.classe.ore', $classe)" salva="Registra" larga>
            <p class="col-12 small text-secondary">Per le attività extrascolastiche e i percorsi in azienda le ore arrivano da sole.</p>
            @include('scuola-lavoro.campi-ore')
            <div class="col-12"><fieldset class="scelta-alunni" data-gruppo-caselle><legend class="h6">Studenti <button type="button" class="btn btn-link btn-xs p-0" data-tutti>Tutti</button></legend>@foreach ($righe as $r)<label><input type="checkbox" name="alunni[]" value="{{ $r['alunno']->id }}" @checked(in_array($r['alunno']->id, (array) old('alunni', [])))> {{ $r['alunno']->nominativo }}</label>@endforeach</fieldset></div>
        </x-modale>
    @endif
</x-layout>
