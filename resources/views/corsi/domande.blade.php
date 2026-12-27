<x-corso :corso="$corso" titolo="Domande" :percorso="[$elemento->titolo => route('corsi.elementi.show', $elemento)]">
    <x-slot:azioni>
        @unless ($bloccato)
            <div class="dropdown"><button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Nuova domanda <x-icona nome="expand" classe="icon-xs icon-white" /></button><div class="dropdown-menu dropdown-menu-end"><div class="link-list-wrapper"><ul class="link-list">
                @foreach (\App\Models\Corsi\Domanda::TIPI as $t => $n)<li><a class="dropdown-item list-item" href="{{ route('corsi.domande.crea', [$elemento, 'tipo' => $t]) }}"><span>{{ $n }}</span></a></li>@endforeach
            </ul></div></div></div>
            <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-importa">Importa</button>
            @if ($archivio->isNotEmpty())<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-archivio">Dall'archivio</button>@endif
        @endunless
    </x-slot:azioni>
    @if ($bloccato)<div class="alert alert-info">Qualcuno ha già iniziato il quiz: le domande non si possono più cambiare. Se una soluzione è sbagliata, correggi i punti dalla pagina di ogni studente.</div>
    @elseif (! $elemento->pubblicato_il && $domande->isNotEmpty())
        <div class="alert alert-info corso-avviso"><span>Il quiz è in bozza.</span><x-azione :url="route('corsi.elementi.pubblica', $elemento)" :dati="['quando' => 'ora']" classe="btn btn-primary btn-xs">Pubblica ora</x-azione><a class="btn btn-outline-primary btn-xs" href="{{ route('corsi.elementi.show', $elemento) }}">Programma</a></div>
    @endif
    @if ($domande->isEmpty())<div class="corso-vuoto"><x-icona nome="consultazioni" classe="icon-primary" /><p>Aggiungi la prima domanda. Poi potrai pubblicare il quiz.</p></div>
    @else<p class="text-secondary">{{ $domande->count() }} {{ $domande->count() === 1 ? 'domanda' : 'domande' }}, {{ \App\Services\CorrezioneQuiz::cifre($quiz->massimo($elemento)) }} punti in tutto.</p>@endif
    <ol class="risposte">
        @foreach ($domande as $d)<li id="domanda-{{ $d->id }}"><small>{{ \App\Models\Corsi\Domanda::TIPI[$d->tipo] }}, {{ \App\Services\CorrezioneQuiz::cifre($d->punti) }} {{ $d->punti == 1 ? 'punto' : 'punti' }}</small><div class="testo-formattato">{!! $d->testo !!}</div>
            @if ($d->chiusa())<p class="mb-1"><small>Giusta</small> {{ $quiz->soluzione($d) }}</p>@endif
            @unless ($bloccato)<div class="corso-comandi"><a class="btn btn-link btn-xs" href="{{ route('corsi.domande.modifica', $d) }}">Modifica</a>@if ($domande->count() > 1)@include('corsi.sposta', ['url' => route('corsi.domande.sposta', $d), 'nome' => $d->breve])@endif <x-azione :url="route('corsi.domande.elimina', $d)" metodo="delete" conferma="Eliminare la domanda?" classe="btn btn-link btn-xs">Elimina</x-azione></div>@endunless</li>@endforeach
    </ol>
    @includeUnless($bloccato, 'corsi.importa-domande', ['azione' => route('corsi.domande.importa', $elemento), 'materie' => null])
    @if ($archivio->isNotEmpty() && ! $bloccato)
        <x-modale id="modale-archivio" titolo="Domande dell'archivio" :azione="route('corsi.domande.archivio', $elemento)" salva="Aggiungi al quiz" larga>
            <div class="col-12 corso-scelta-domande">@foreach ($archivio as $d)<label><input type="checkbox" name="domande[]" value="{{ $d->id }}"><span>{{ $d->breve }}<small>{{ \App\Models\Corsi\Domanda::TIPI[$d->tipo] }}{{ $d->materia ? ' · '.$d->materia->nome : '' }}{{ $d->user_id !== auth()->id() ? ' · '.$d->user?->nominativo : '' }}</small></span></label>@endforeach</div>
        </x-modale>
    @endif
</x-corso>
