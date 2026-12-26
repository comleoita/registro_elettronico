@use('App\Models\Autorizzazione')
@php($u = auth()->user())
<x-layout titolo="Gite e autorizzazioni">
    @if ($crea)<x-slot:azioni>@can('dirigenza')<a class="btn btn-outline-primary btn-sm" href="{{ route('moduli.autorizzazioni.regole') }}">Chi approva</a>@endcan<a class="btn btn-primary btn-sm" href="{{ route('moduli.autorizzazioni.create') }}">Nuova gita o iniziativa</a></x-slot:azioni> @endif
    <form class="row align-items-end"><x-campo nome="q" etichetta="Titolo" :valore="request('q')" col="col-md-4" /><x-scelta nome="periodo" etichetta="Periodo" :opzioni="['prossime' => 'In programma', 'passate' => 'Passate']" :valore="request('periodo')" col="col-md-3" data-invia /><div class="col-md-2 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    <x-tabella :colonne="['Iniziativa', 'Quando', 'Classi', 'Autorizzati', 'Mancano', 'Stato']" vuoto="Nessuna iniziativa.">
        @foreach ($autorizzazioni as $a)
            @php($visibili = $a->vedeTutti($u) ? null : $a->classiVisibili($u))
            @php($miei = $a->alunni->filter(fn ($s) => $visibili === null || $visibili->contains($s->pivot->classe_id)))
            @php($esiti = $a->esiti()->only($miei->pluck('id'))->countBy())
            <tr><td><a href="{{ route('moduli.autorizzazioni.show', $a) }}">{{ $a->titolo }}</a><br><small class="text-secondary">{{ Autorizzazione::TIPI[$a->tipo] }}, {{ $a->autore->nominativo }}</small></td><td>{{ $a->periodo }}<br><small>Risposte entro il @giorno($a->scadenza)</small></td><td>{{ $miei->pluck('pivot.classe_id')->unique()->count() }}</td>
                <td>{{ $esiti['autorizzato'] ?? 0 }} su {{ $miei->count() }}@if ($esiti['contrasto'] ?? 0)<br><small class="insufficiente">{{ $esiti['contrasto'] }} da chiarire</small>@endif</td><td>{{ $esiti['manca'] ?? 0 }}</td><td><span class="stato">{{ $a->stato }}</span></td></tr>
        @endforeach
    </x-tabella>{{ $autorizzazioni->links('pagine') }}
</x-layout>
