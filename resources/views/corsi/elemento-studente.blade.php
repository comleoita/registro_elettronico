@php
    $stato = \App\Models\Corsi\Consegna::situazione($elemento, $consegna);
    $restituito = $consegna?->stato === 'restituita';
    $lavora = $studente && $elemento->tipo === 'compito' && $elemento->da_consegnare && ($consegna ? $consegna->modificabile() : $elemento->aperto());
    $file = $consegna?->allegati ?? collect();
    $aperto = $tentativi->first->aperto();
    $chiusi = $tentativi->reject->aperto();
    $rimasti = $elemento->tipo === 'quiz' ? $quiz->tentativiRimasti($elemento, $tentativi->count(), $consegna) : null;
    $risultati = $elemento->tipo === 'quiz' && $chiusi->isNotEmpty() && $quiz->risultatiVisibili($elemento, $consegna);
    $migliore = $quiz->migliore($tentativi);
@endphp
<x-corso :corso="$corso" :titolo="$elemento->titolo">
    @if ($figli->count() > 1)<nav class="scelta-figlio" aria-label="Figli">@foreach ($figli as $f)<a @class(['btn btn-sm', 'btn-primary' => $f->is($alunno), 'btn-outline-primary' => ! $f->is($alunno)]) href="{{ route('corsi.elementi.show', [$elemento, 'alunno' => $f->id]) }}">{{ $f->nome }}</a>@endforeach</nav>@endif
    @include('corsi.intestazione')
    @if ($elemento->tipo === 'compito' && $elemento->valutabile() || $elemento->tipo === 'quiz')<p class="corso-situazione">@include('corsi.stato', ['stato' => $stato])
        @if ($stato === 'manca' && $elemento->aperto()) Il termine è passato, ma si può ancora consegnare. @elseif ($stato === 'manca') La consegna è chiusa. @elseif ($consegna?->consegnata_il) Consegnato il {{ $consegna->consegnata_il->translatedFormat('j F, H:i') }}. @endif</p>@endif

    @if ($restituito)
        <x-scheda titolo="Valutazione" class="corso-esito">
            @if ($consegna->voto !== null)<p class="corso-voto"><span class="voto voto-{{ $consegna->colore }}">{{ $consegna->voto_testo }}</span> {{ $consegna->voto_id ? 'Riportato nel registro.' : '' }}</p>@endif
            @if ($consegna->giudizio)<p class="testo-libero">{{ $consegna->giudizio }}</p>@endif
            @if ($elemento->griglia && $consegna->livelli)@include('corsi.griglia-esito', ['griglia' => $elemento->griglia, 'livelli' => $consegna->livelli])@endif
            @if ($consegna->rifare)<p class="mb-0"><strong>Il docente chiede di correggere il lavoro e consegnarlo di nuovo.</strong></p>@elseif (! $consegna->valutata())<p class="mb-0">Il docente ha visto il lavoro.</p>@endif
        </x-scheda>
    @endif
    @include('corsi.contenuto')

    @if ($elemento->tipo === 'compito' && $elemento->da_consegnare)
        @if ($lavora)
            <x-scheda titolo="Il tuo lavoro"><form method="post" action="{{ route('corsi.consegna', $elemento) }}" enctype="multipart/form-data">@csrf @method('put')
                <div class="row"><x-area nome="testo" etichetta="Testo" righe="6" :valore="$consegna?->testo" data-editor="breve" /></div>
                @include('corsi.file', ['file' => $file, 'togli' => true])
                <div class="mb-4"><label for="file-consegna">Aggiungi file (massimo 10, da 10 MB ciascuno)</label><input class="form-control" type="file" id="file-consegna" name="allegati[]" multiple><small class="form-text">Anche foto del quaderno. Documenti, immagini, fogli di calcolo, presentazioni e zip.</small></div>
                <button class="btn btn-primary" name="azione" value="consegna">Consegna</button>
                @unless ($restituito)<button class="btn btn-outline-primary" name="azione" value="bozza">Salva bozza</button>@endunless
            </form></x-scheda>
        @elseif ($consegna && ($consegna->leggibile() || $studente) && ($consegna->testo || $file->isNotEmpty()))
            <x-scheda :titolo="$studente ? 'Il tuo lavoro' : 'Il lavoro di '.$alunno->nome">
                @if ($consegna->testo)<div class="testo-formattato mb-3">{!! $consegna->testo !!}</div>@endif
                @include('corsi.file', ['file' => $file])
                @if ($studente && $consegna->stato === 'consegnata' && $elemento->aperto() && ! $consegna->valutata())<x-azione :url="route('corsi.ritira', $elemento)" conferma="Ritirare la consegna? Dovrai consegnare di nuovo." classe="btn btn-outline-primary btn-sm">Ritira la consegna</x-azione>@endif
            </x-scheda>
        @endif
    @endif

    @if ($elemento->tipo === 'quiz')
        @if ($studente && $aperto)
            <div class="scheda corso-via"><p>Hai un tentativo iniziato alle {{ $aperto->iniziato_il->format('H:i') }}{{ $aperto->scade_il ? ': il tempo scade alle '.$aperto->scade_il->format('H:i') : '' }}.</p><a class="btn btn-primary" href="{{ route('corsi.tentativi.show', $aperto) }}">Riprendi il quiz</a></div>
        @elseif ($studente && $elemento->aperto() && ! $restituito && $rimasti !== 0 && $elemento->domande->isNotEmpty())
            <div class="scheda corso-via"><p>{{ $elemento->regola('durata') ? 'Quando inizi parte il tempo: '.$elemento->regola('durata').' minuti, anche se chiudi la pagina.' : 'Le risposte si salvano da sole mentre scrivi.' }}{{ $chiusi->isNotEmpty() && $rimasti !== null ? ' Tentativi rimasti: '.$rimasti.'.' : '' }}</p>
                <x-azione :url="route('corsi.inizia', $elemento)" :conferma="$elemento->regola('durata') ? 'Iniziare ora? Il tempo parte subito.' : null" classe="btn btn-primary">{{ $chiusi->isEmpty() ? 'Inizia il quiz' : 'Prova di nuovo' }}</x-azione></div>
        @endif
        @if ($risultati)
            <x-scheda titolo="Risultato"><p class="corso-voto"><strong>{{ \App\Services\CorrezioneQuiz::cifre($migliore->punti) }}</strong> punti su {{ \App\Services\CorrezioneQuiz::cifre($quiz->massimo($elemento)) }}{{ $migliore->corretto() ? '' : ' (alcune risposte aspettano il docente)' }}</p>
                @include('corsi.risposte', ['tentativo' => $migliore, 'corrette' => $quiz->correttoVisibile($elemento, $consegna, $tentativi), 'modifica' => false])</x-scheda>
        @elseif ($chiusi->isNotEmpty())
            <p>{{ $elemento->regola('risultati') === 'scadenza' ? 'I risultati si vedranno dopo la scadenza.' : 'I risultati si vedranno quando il docente restituirà la valutazione.' }}</p>
        @endif
    @endif

    @if ($studente && $elemento->valutabile())@include('corsi.messaggi', ['vuoto' => 'Hai un dubbio? Scrivi al docente: leggono i docenti del corso e la dirigenza, non i compagni.', 'scrive' => $corso->scrivibile()])@endif
</x-corso>
