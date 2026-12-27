<x-layout titolo="Archivio delle domande" :percorso="['Classe virtuale' => route('corsi.index')]">
    <x-slot:azioni><div class="dropdown"><button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Nuova domanda <x-icona nome="expand" classe="icon-xs icon-white" /></button><div class="dropdown-menu dropdown-menu-end"><div class="link-list-wrapper"><ul class="link-list">
        @foreach (\App\Models\Corsi\Domanda::TIPI as $t => $n)<li><a class="dropdown-item list-item" href="{{ route('corsi.archivio.crea', ['tipo' => $t]) }}"><span>{{ $n }}</span></a></li>@endforeach
    </ul></div></div></div><button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-importa">Importa</button></x-slot:azioni>
    <p>Domande da riusare nei quiz: le tue e quelle condivise dai colleghi delle stesse materie.</p>
    @if ($materie->count() > 1)<form class="row"><x-scelta nome="materia" etichetta="Materia" :opzioni="$materie" :valore="request('materia')" vuoto="Tutte" col="col-md-4" data-invia /></form>@endif
    @if ($domande->isEmpty())<div class="corso-vuoto"><x-icona nome="consultazioni" classe="icon-primary" /><p>L'archivio è vuoto.</p></div>@endif
    <ul class="corso-persone">@foreach ($domande as $d)<li><span>{{ $d->breve }}<br><small>{{ \App\Models\Corsi\Domanda::TIPI[$d->tipo] }}{{ $d->materia ? ' · '.$d->materia->nome : '' }}{{ $d->user_id !== auth()->id() ? ' · di '.$d->user?->nominativo : ($d->condivisa ? ' · condivisa' : '') }}</small></span>
        @if ($d->user_id === auth()->id())<span><a class="btn btn-link btn-xs" href="{{ route('corsi.domande.modifica', $d) }}">Modifica</a><x-azione :url="route('corsi.domande.elimina', $d)" metodo="delete" conferma="Eliminare la domanda dall'archivio? Nei quiz che la usano resta." classe="btn btn-link btn-xs">Elimina</x-azione></span>@endif</li>@endforeach</ul>
    {{ $domande->links('pagine') }}
    @include('corsi.importa-domande', ['azione' => route('corsi.archivio.importa'), 'materie' => $mie])
</x-layout>
