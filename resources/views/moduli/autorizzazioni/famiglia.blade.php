@use('App\Models\Autorizzazione')
<x-layout titolo="Gite e autorizzazioni">
    <p>@if (request('periodo') === 'passate')<a href="{{ route('moduli.autorizzazioni.index') }}">Mostra quelle in programma</a>@else<a href="{{ route('moduli.autorizzazioni.index', ['periodo' => 'passate']) }}">Mostra quelle passate</a>@endif</p>
    <x-tabella :colonne="['Iniziativa', 'Quando', 'Studente', 'Risposta', '']" vuoto="Nessuna iniziativa.">
        @foreach ($autorizzazioni as $a)@foreach ($a->alunni as $s)
            @php($esito = Autorizzazione::esito($a->risposte->where('alunno_id', $s->id)))
            <tr><td><a href="{{ route('moduli.autorizzazioni.show', $a) }}">{{ $a->titolo }}</a><br><small class="text-secondary">{{ Autorizzazione::TIPI[$a->tipo] }}</small></td><td>{{ $a->periodo }}</td><td>{{ $s->nome }}</td>
                <td>@if ($a->annullata_il)<span class="stato">Annullata</span>@else<span class="stato esito-{{ $esito }}">{{ Autorizzazione::ESITI[$esito] }}</span>@endif</td><td>@if ($a->aperta() && $esito === 'manca')<a class="btn btn-primary btn-xs" href="{{ route('moduli.autorizzazioni.show', $a) }}">Rispondi entro il @giorno($a->scadenza)</a>@endif</td></tr>
        @endforeach @endforeach
    </x-tabella>{{ $autorizzazioni->links('pagine') }}
</x-layout>
