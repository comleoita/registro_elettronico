{{-- Permessi d'orario e autorizzazioni del giorno nel registro di classe. --}}
@php
    ['permessi' => $permessi, 'iniziative' => $iniziative] = app(\App\Services\ModuliFamiglie::class)->registro($classe, $data, $alunni);
    $registrabile = $scrive && ! $data->isFuture() && ! $chiusura && ! $bloccato;
@endphp
@if ($permessi->isNotEmpty() && ! $chiusura)<x-scheda titolo="Permessi di entrata e uscita">
    <x-tabella :colonne="['Studente', 'Permesso', 'Nel registro']">
        @foreach ($permessi as $p)
            @php($r = $p['richiesta'])
            <tr><td>{{ $p['alunno']->nominativo }}@if ($r->verso === 'uscita' && ! $p['alunno']->maggiorenne())<br><small class="text-secondary">Uscita autonoma {{ $p['alunno']->uscita_autonoma ? 'autorizzata' : 'non autorizzata' }}</small>@endif</td>
                <td>{{ $r->permesso }}@if ($r->codice === 'deroga') <span class="stato">Permanente</span>@endif @foreach (array_filter($r->lette(true), fn ($x) => $x[1] !== '') as [$d, $v])<br><small>{{ $d }}: {{ $v }}</small>@endforeach</td>
                <td>@if ($p['evento']?->giustificata()){{ $r->verso === 'uscita' ? 'Uscita' : 'Entrata' }} registrata e giustificata
                    @elseif ($p['assente'])Assente
                    @elseif ($registrabile)<x-azione :url="route('moduli.richieste.registra', [$r, $classe])" :dati="['data' => $data->format('Y-m-d')]" classe="btn btn-primary btn-xs" :aria-label="($r->verso === 'uscita' ? 'Registra l\'uscita di ' : 'Registra l\'entrata di ').$p['alunno']->nominativo">{{ $r->verso === 'uscita' ? 'Registra l\'uscita' : 'Registra l\'entrata' }}</x-azione>
                    @else Da registrare @endif</td></tr>
        @endforeach
    </x-tabella></x-scheda>@endif
@foreach ($iniziative as $x)
    @php($a = $x['autorizzazione'])
    <x-scheda :titolo="$a->titolo"><p>{{ \App\Models\Autorizzazione::TIPI[$a->tipo] }}, {{ $a->orario }}{{ $a->luogo ? ', '.$a->luogo : '' }}. Accompagnatori: {{ $a->elenco_accompagnatori }}. <a href="{{ route('moduli.autorizzazioni.show', $a) }}">Apri</a></p>
        @foreach (\App\Models\Autorizzazione::ESITI as $k => $n)@if (isset($x['gruppi'][$k]))<p class="mb-1"><span class="stato esito-{{ $k }}">{{ $n }}: {{ $x['gruppi'][$k]->count() }}</span> {{ $x['gruppi'][$k]->pluck('nominativo')->join(', ') }}</p>@endif @endforeach
        @if ($registrabile && isset($x['gruppi']['autorizzato']))<button type="button" class="btn btn-outline-primary btn-xs mt-2" data-modale="#cambia-presenza" data-dati="{{ json_encode(['titolo' => 'Studenti autorizzati: '.$x['gruppi']['autorizzato']->count(), 'alunni' => $x['gruppi']['autorizzato']->pluck('id')->values(), 'campi' => ['stato' => 'gita', 'motivazione' => $a->titolo]]) }}">Segna in gita chi è autorizzato</button>@endif</x-scheda>
@endforeach
