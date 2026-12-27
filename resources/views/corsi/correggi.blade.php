@php
    $stato = \App\Models\Corsi\Consegna::situazione($elemento, $consegna->exists ? $consegna : null);
    $aGiudizio = $corso->aGiudizio();
    $voto = old('voto', $consegna->voto);
@endphp
<x-corso :corso="$corso" :titolo="$alunno->nominativo" :percorso="[$elemento->titolo => route('corsi.elementi.show', $elemento)]">
    <x-slot:azioni>
        @if ($precedente)<a class="btn btn-outline-primary btn-sm" rel="prev" href="{{ route('corsi.correggi', [$elemento, $precedente]) }}">Precedente</a>@endif
        @if ($posizione)<span class="corso-posizione">{{ $posizione }} di {{ $totale }}</span>@endif
        @if ($successivo)<a class="btn btn-outline-primary btn-sm" rel="next" href="{{ route('corsi.correggi', [$elemento, $successivo]) }}">Successivo</a>@endif
    </x-slot:azioni>
    <p class="corso-situazione">@include('corsi.stato', ['stato' => $stato === 'bozza' ? 'da_fare' : $stato]) @if ($consegna->consegnata_il)Consegnato il {{ $consegna->consegnata_il->translatedFormat('j F Y, H:i') }}{{ $consegna->invii > 1 && $elemento->tipo === 'compito' ? ', '.$consegna->invii.'ª consegna' : '' }}.@endif</p>
    <form method="post" action="{{ route('corsi.valuta', [$elemento, $alunno]) }}" id="valuta">@csrf @method('put')</form>
    <div class="row">
        <div class="col-lg-7">
            <x-scheda titolo="Lavoro">
                @if ($elemento->tipo === 'quiz')
                    @if ($tentativi->reject->aperto()->count() > 1)<nav class="scelta-figlio" aria-label="Tentativi">@foreach ($tentativi->reject->aperto() as $t)<a @class(['btn btn-xs', 'btn-primary' => $t->is($tentativo), 'btn-outline-primary' => ! $t->is($tentativo)]) href="{{ route('corsi.correggi', [$elemento, $alunno, 'tentativo' => $t->id]) }}">{{ $t->numero }}° tentativo: {{ \App\Services\CorrezioneQuiz::cifre($t->punti) }}</a>@endforeach</nav>@endif
                    @if ($tentativo)
                        <p class="corso-voto"><strong>{{ \App\Services\CorrezioneQuiz::cifre($tentativo->punti) }}</strong> punti su {{ \App\Services\CorrezioneQuiz::cifre($quiz->massimo($elemento)) }}{{ $tentativo->is($migliore) && $tentativi->count() > 1 ? ', il migliore' : '' }}</p>
                        @if ($gestisce)<input type="hidden" name="tentativo" value="{{ $tentativo->id }}" form="valuta">@endif
                        @include('corsi.risposte', ['corrette' => true, 'modifica' => $gestisce])
                    @else<p class="text-secondary">{{ $tentativi->isEmpty() ? 'Non ha ancora svolto il quiz.' : 'Sta svolgendo il quiz.' }}</p>@endif
                @elseif ($consegna->exists && $consegna->leggibile())
                    @if ($consegna->testo)<div class="testo-formattato mb-3">{!! $consegna->testo !!}</div>@endif
                    @include('corsi.file', ['file' => $allegati])
                @else<p class="text-secondary mb-0">Non ha ancora consegnato.</p>@endif
            </x-scheda>
            @if ($corso->insegna(auth()->user()))@include('corsi.messaggi', ['vuoto' => 'Scrivi in privato allo studente: i compagni e i genitori non leggono.', 'scrive' => $gestisce])@endif
        </div>
        <div class="col-lg-5"><div class="corso-valuta">
            <x-scheda titolo="Valutazione">
                @if ($gestisce)
                    @if ($elemento->griglia)
                        <div class="griglia-correzione" data-griglia="{{ json_encode(['livelli' => array_column($elemento->griglia['livelli'], 'punti'), 'giudizio' => $aGiudizio]) }}">
                            @foreach ($elemento->griglia['criteri'] as $i => $c)<fieldset><legend>{{ $c['nome'] }}</legend>@if ($c['descrizione'])<small>{{ $c['descrizione'] }}</small>@endif<div class="corso-livelli">@foreach ($elemento->griglia['livelli'] as $j => $l)<label><input type="radio" name="livelli[{{ $i }}]" value="{{ $j }}" form="valuta" @checked((string) old("livelli.$i", $consegna->livelli[$i] ?? '') === (string) $j)><span>{{ $l['nome'] }}</span></label>@endforeach</div></fieldset>@endforeach
                        </div>
                    @endif
                    <div class="row">
                        <x-scelta nome="voto" :etichetta="$aGiudizio ? 'Giudizio sintetico' : 'Voto'" :opzioni="$scelte" :valore="$voto" vuoto="Nessuno" col="col-12" form="valuta" />
                        <p class="col-12 small corso-proposta" @if ($proposta === null) hidden @endif>Proposta dal punteggio: <button type="button" class="btn btn-link btn-xs p-0" data-proposta="{{ $proposta }}">{{ $proposta === null ? '' : ($scelte[$proposta] ?? $proposta) }}</button></p>
                        <x-area nome="giudizio" etichetta="Giudizio" :valore="$consegna->giudizio" righe="4" maxlength="5000" form="valuta" />
                        @if ($elemento->tipo === 'compito')<x-spunta nome="rifare" etichetta="Da correggere e consegnare di nuovo" :valore="$consegna->rifare" col="col-12" form="valuta" />@endif
                    </div>
                    @if ($attesa > 1 || ($attesa === 1 && $consegna->stato !== 'consegnata'))<label class="corso-prossimo"><input type="checkbox" name="prossimo" value="1" form="valuta" checked> Poi passa al prossimo da correggere</label>@endif
                    <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary btn-sm" name="azione" value="restituisci" form="valuta">{{ $consegna->stato === 'restituita' ? 'Aggiorna e avvisa' : 'Restituisci' }}</button><button class="btn btn-outline-primary btn-sm" name="azione" value="salva" form="valuta">Salva</button></div>
                    <p class="form-text mb-0">{{ $consegna->stato === 'restituita' ? 'Lo studente vede già la valutazione.' : 'Lo studente vede voto e giudizio solo dopo la restituzione.' }}</p>
                @elseif ($consegna->valutata())
                    @if ($consegna->voto !== null)<p class="corso-voto"><span class="voto voto-{{ $consegna->colore }}">{{ $consegna->voto_testo }}</span></p>@endif
                    <p class="testo-libero">{{ $consegna->giudizio }}</p>
                    @if ($elemento->griglia && $consegna->livelli)@include('corsi.griglia-esito', ['griglia' => $elemento->griglia, 'livelli' => $consegna->livelli])@endif
                @else<p class="text-secondary mb-0">Non ancora valutato.</p>@endif
                @if ($consegna->votoRegistro)<p class="mt-3 mb-0 small">Nel registro: <x-voto :voto="$consegna->votoRegistro" /></p>@endif
            </x-scheda>
            @if ($gestisce && $elemento->tipo === 'quiz' && $tentativi->isNotEmpty() && $elemento->regola('tentativi'))<x-azione :url="route('corsi.altro-tentativo', [$elemento, $alunno])" :conferma="'Permettere a '.$alunno->nome.' di svolgere ancora il quiz?'" classe="btn btn-outline-primary btn-xs">Concedi un altro tentativo</x-azione>@endif
        </div></div>
    </div>
</x-corso>
