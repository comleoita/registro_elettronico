<x-corso :corso="$corso" scheda="lezioni" :gestisce="$gestisce">
    @if ($gestisce)<p><button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-argomento" data-dati="{{ json_encode(['titolo' => 'Nuovo argomento', 'campi' => ['titolo' => '']]) }}">Nuovo argomento</button></p>@endif
    @if ($elementi->isEmpty() && $argomenti->isEmpty())<div class="corso-vuoto"><x-icona nome="lezioni" classe="icon-primary" /><p>{{ $gestisce ? 'Crea gli argomenti del programma e raccogli qui lezioni, materiali e compiti.' : 'Non ci sono ancora lezioni.' }}</p></div>@endif
    @foreach ([...$argomenti, null] as $arg)
        @php($voci = $elementi[$arg->id ?? 0] ?? collect())
        @continue($voci->isEmpty() && (! $arg || ! $gestisce))
        <section class="corso-gruppo" @if ($arg) id="argomento-{{ $arg->id }}" @endif>
            <header><h2 class="h5">{{ $arg->titolo ?? ($argomenti->isEmpty() ? 'Contenuti' : 'Senza argomento') }}</h2>
                @if ($gestisce && $arg)<div class="corso-comandi">
                    <a class="btn btn-link btn-xs" href="{{ route('corsi.aggiungi', [$corso, 'materiale', 'argomento' => $arg->id]) }}">Aggiungi qui</a>
                    <button type="button" class="btn btn-link btn-xs" data-modale="#modale-rinomina" data-dati="{{ json_encode(['azione' => route('corsi.argomenti.aggiorna', $arg), 'campi' => ['titolo' => $arg->titolo]]) }}">Rinomina</button>
                    <x-azione :url="route('corsi.argomenti.sposta', $arg)" :dati="['verso' => 'su']" classe="btn btn-link btn-xs" aria-label="Sposta su {{ $arg->titolo }}">Su</x-azione>
                    <x-azione :url="route('corsi.argomenti.sposta', $arg)" :dati="['verso' => 'giu']" classe="btn btn-link btn-xs" aria-label="Sposta giù {{ $arg->titolo }}">Giù</x-azione>
                    <x-azione :url="route('corsi.argomenti.elimina', $arg)" metodo="delete" conferma="Eliminare l'argomento? I contenuti restano, senza argomento." classe="btn btn-link btn-xs">Elimina</x-azione>
                </div>@endif</header>
            @if ($voci->isEmpty())<p class="text-secondary">Ancora vuoto: gli studenti non lo vedono.</p>@endif
            <ul class="corso-righe">
                @foreach ($voci as $e)
                    @if ($gestisce && $voci->count() > 1)
                        @include('corsi.riga', ['e' => $e, 'coda' => new \Illuminate\Support\HtmlString(view('corsi.sposta', ['url' => route('corsi.elementi.sposta', $e), 'nome' => $e->titolo])->render())])
                    @else
                        @include('corsi.riga', ['e' => $e])
                    @endif
                @endforeach
            </ul>
        </section>
    @endforeach
    @if ($gestisce)
        <x-modale id="modale-argomento" titolo="Nuovo argomento" :azione="route('corsi.argomenti.crea', $corso)" salva="Aggiungi"><x-campo nome="titolo" etichetta="Titolo" col="col-12" maxlength="120" required /></x-modale>
        <x-modale id="modale-rinomina" titolo="Rinomina argomento" :azione="route('corsi.argomenti.crea', $corso)" metodo="put"><x-campo nome="titolo" etichetta="Titolo" col="col-12" maxlength="120" required /></x-modale>
    @endif
</x-corso>
