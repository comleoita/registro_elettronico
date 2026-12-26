@php
    $tipi = \App\Models\RegistroArchiviato::TIPI;
    $u = auth()->user();
@endphp
<x-layout titolo="Archivio dei registri">
    <form class="row align-items-end">
        <x-scelta nome="anno" etichetta="Anno scolastico" :opzioni="$anni->pluck('nome', 'id')" :valore="$anno?->id" col="col-md-3" />
        @if ($u->gestione())<x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->pluck('nome', 'id')" :valore="request('classe')" vuoto="Tutte" col="col-md-2" />
        <x-scelta nome="tipo" etichetta="Documento" :opzioni="$tipi" :valore="request('tipo')" vuoto="Tutti" col="col-md-3" />@endif
        <x-campo nome="q" etichetta="Nome" :valore="request('q')" col="col-md-2" />
        <div class="col-md-2"><div class="form-group"><button class="btn btn-primary btn-sm">Mostra</button></div></div>
    </form>

    @if ($u->dirigenza() && $anno)
        <x-scheda titolo="Copia in PDF del {{ $anno->nome }}">
            @if ($mancanti)
                <p>Documenti pronti: {{ $fatti }}. <strong>Da creare o aggiornare: {{ $mancanti }}.</strong>@if ($anno->corrente && today() <= $anno->fine) Le lezioni sono in corso: i registri creati adesso sono provvisori e a fine anno andranno rifatti.@endif</p>
                <form method="post" action="{{ route('archivio.crea', $anno) }}" data-archivia>@csrf
                    <button class="btn btn-primary btn-sm">Crea i documenti</button>
                    <progress class="w-100 mt-3" max="{{ $mancanti }}" value="0" hidden aria-label="Avanzamento"></progress><p class="mb-0 mt-2" data-stato role="status"></p></form>
            @else<p class="mb-0">{{ $fatti ? "L'archivio è completo: $fatti documenti." : 'In questo anno non c\'è ancora nulla da archiviare.' }}</p>@endif
        </x-scheda>
    @endif

    @if ($registri)
        <x-scheda titolo="Documenti">
            <x-tabella :colonne="['Documento', 'Tipo', 'Creato il', '']" vuoto="Nessun documento.">
                @foreach ($registri as $r)<tr><td>{{ $r->titolo }}</td><td>{{ $tipi[$r->tipo] }}</td><td>{{ $r->updated_at->format('d/m/Y H:i') }}</td><td><a href="{{ route('archivio.scarica', $r) }}" aria-label="Scarica {{ $r->titolo }}">Scarica</a></td></tr>@endforeach
            </x-tabella>{{ $registri->links() }}
        </x-scheda>
    @elseif ($classi->isNotEmpty())
        <x-scheda titolo="Classi">
            <x-tabella :colonne="['Classe', 'Documenti', '']">
                @foreach ($classi as $c)<tr><td><strong>{{ $c->nome }}</strong><br><small class="text-secondary">{{ $c->indirizzo }}</small></td><td>{{ $numeri[$c->id]->sum('n') }}</td>
                    <td class="text-end"><a class="btn btn-outline-primary btn-xs" href="{{ route('archivio.index', ['anno' => $anno->id, 'classe' => $c->id]) }}">Apri</a> <a class="btn btn-outline-primary btn-xs" href="{{ route('archivio.zip', [$anno, $c]) }}">Scarica tutto</a>@if ($u->dirigenza()) <x-azione :url="route('archivio.rifai', [$anno, $c])" conferma="Rifare tutti i documenti della {{ $c->nome }}? Quelli attuali saranno sostituiti.">Rifai</x-azione>@endif</td></tr>@endforeach
            </x-tabella>
        </x-scheda>
    @endif
</x-layout>
