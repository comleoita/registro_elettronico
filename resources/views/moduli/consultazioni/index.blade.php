@use('App\Models\Consultazione')
@php($u = auth()->user())
<x-layout titolo="Consultazioni">
    @can('gestione')<x-slot:azioni>@can('dirigenza')<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-soglia">Tutela dell'anonimato</button> @endcan<a class="btn btn-primary btn-sm" href="{{ route('moduli.consultazioni.create') }}">Nuova consultazione</a></x-slot:azioni> @endcan
    @if ($ricevute->isNotEmpty() || ! $u->gestione())<x-scheda titolo="Rivolte a te"><x-tabella :colonne="['Consultazione', 'Si chiude il', '']" vuoto="Nessuna consultazione.">
        @foreach ($ricevute as $c)<tr><td><a href="{{ route('moduli.consultazioni.show', $c) }}">{{ $c->titolo }}</a><br><small class="text-secondary">{{ $c->anonima ? 'Anonima' : 'Nominale' }}</small></td><td>@giorno($c->chiude)</td><td>@if ($daFare->contains($c->id))<a class="btn btn-primary btn-xs" href="{{ route('moduli.consultazioni.show', $c) }}">Rispondi</a>@else<span class="stato">{{ $c->chiusa() ? 'Chiusa' : 'Hai risposto' }}</span>@endif</td></tr>@endforeach
    </x-tabella></x-scheda>@endif
    @if ($gestite)<x-scheda titolo="Tutte le consultazioni"><x-tabella :colonne="['Consultazione', 'Periodo', 'Partecipazione', 'Stato']" vuoto="Nessuna consultazione.">
        @foreach ($gestite as $c)@php([$n, $tot] = $c->partecipazione())<tr><td><a href="{{ route('moduli.consultazioni.show', $c) }}">{{ $c->titolo }}</a><br><small class="text-secondary">{{ $c->anonima ? 'Anonima' : 'Nominale' }}, {{ mb_strtolower(collect($c->ruoli)->map(fn ($r) => Consultazione::RUOLI[$r])->join(', ')) }}</small></td><td>@giorno($c->apre) - @giorno($c->chiude)</td><td>{{ $tot ? "$n su $tot (".round($n * 100 / $tot).'%)' : '-' }}</td><td><span class="stato">{{ $c->stato }}</span></td></tr>@endforeach
    </x-tabella>{{ $gestite->links('pagine') }}</x-scheda>@endif
    @can('dirigenza')<x-modale id="modale-soglia" titolo="Tutela dell'anonimato" :azione="route('moduli.consultazioni.soglia')" metodo="put"><x-campo nome="soglia" etichetta="Risposte minime per mostrare gli esiti" tipo="number" :min="Consultazione::SOGLIA_MINIMA" max="100" :valore="Consultazione::sogliaScuola()" aiuto="Vale per le consultazioni pubblicate da ora in poi." /></x-modale>@endcan
</x-layout>
