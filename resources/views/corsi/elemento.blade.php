@php
    $u = auth()->user();
    $stati = $alunni->mapWithKeys(fn ($a) => [$a->id => \App\Models\Corsi\Consegna::situazione($elemento, $consegne[$a->id] ?? null)]);
    $fatti = $stati->filter(fn ($s) => in_array($s, ['consegnata', 'ritardo', 'restituita', 'rifare'], true))->count();
    $attesa = $stati->filter(fn ($s) => in_array($s, ['consegnata', 'ritardo'], true));
    $daRestituire = $consegne->filter(fn ($c) => $c->stato !== 'restituita' && $c->valutata())->count();
    $restituiti = $consegne->filter(fn ($c) => $c->stato === 'restituita' && $c->voto !== null);
    $daRiportare = $restituiti->whereNull('voto_id')->count();
    $diversi = $restituiti->filter(fn ($c) => $c->votoDiverso())->count();
@endphp
<x-corso :corso="$corso" :titolo="$elemento->titolo">
    @if ($gestisce)<x-slot:azioni>
        @if ($elemento->tipo === 'quiz')<a class="btn btn-outline-primary btn-sm" href="{{ route('corsi.domande', $elemento) }}">Domande</a>@endif
        <a class="btn btn-outline-primary btn-sm" href="{{ route('corsi.elementi.modifica', $elemento) }}">Modifica</a>
        <x-azione :url="route('corsi.elementi.elimina', $elemento)" metodo="delete" :conferma="$consegne->isEmpty() ? 'Eliminare definitivamente?' : 'Eliminare anche tutti i lavori e le valutazioni degli studenti? Non si può annullare.'" classe="btn btn-outline-danger btn-sm">Elimina</x-azione>
    </x-slot:azioni> @endif
    @include('corsi.intestazione')
    @if ($gestisce && ! $elemento->pubblicato())
        <div class="alert alert-info corso-avviso"><span>{{ $elemento->programmato() ? 'Uscirà il '.$elemento->pubblicato_il->translatedFormat('j F Y \a\l\l\e H:i').'.' : 'È una bozza: gli studenti non lo vedono.' }}</span>
            <x-azione :url="route('corsi.elementi.pubblica', $elemento)" :dati="['quando' => 'ora']" classe="btn btn-primary btn-xs">Pubblica ora</x-azione>
            <button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-programma">Programma</button></div>
        <x-modale id="modale-programma" titolo="Programma la pubblicazione" :azione="route('corsi.elementi.pubblica', $elemento)" salva="Programma"><input type="hidden" name="quando" value="data"><x-campo nome="pubblica_il" etichetta="Pubblica il" tipo="datetime-local" :valore="$elemento->programmato() ? $elemento->pubblicato_il->format('Y-m-d\TH:i') : null" col="col-12" required /></x-modale>
    @endif
    @include('corsi.contenuto')
    @if ($gestisce && $elemento->pubblicato() && $fatti === 0 && $tentativi->isEmpty())<p><x-azione :url="route('corsi.elementi.pubblica', $elemento)" :dati="['quando' => 'bozza']" classe="btn btn-link btn-xs p-0">Riporta in bozza</x-azione></p>@endif

    @if ($elemento->valutabile() && $elemento->pubblicato())
        <x-scheda titolo="Lavori degli studenti">
            <x-slot:azioni>
                @if ($attesa->isNotEmpty() && $gestisce)<a class="btn btn-primary btn-xs" href="{{ route('corsi.correggi', [$elemento, $attesa->keys()->first()]) }}">Correggi ({{ $attesa->count() }})</a>@endif
                @if ($gestisce && $daRestituire)<x-azione :url="route('corsi.restituisci', $elemento)" conferma="Restituire i lavori già valutati? Gli studenti vedranno voto e giudizio." classe="btn btn-outline-primary btn-xs">Restituisci i valutati ({{ $daRestituire }})</x-azione> @endif
                @if ($cattedra && ($daRiportare || $diversi))<button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-registro">Riporta nel registro ({{ $daRiportare + $diversi }})</button>@endif
                @if ($elemento->tipo === 'compito' && $corso->insegna($u) && $consegne->contains(fn ($c) => $c->leggibile()))<a class="btn btn-outline-primary btn-xs" href="{{ route('corsi.zip', $elemento) }}">Scarica tutti</a>@endif
            </x-slot:azioni>
            <p class="corso-numeri"><span><strong>{{ $fatti }}</strong> di {{ $alunni->count() }} consegnati</span><span><strong>{{ $stati->filter(fn ($s) => $s === 'manca')->count() }}</strong> mancano</span><span><strong>{{ $attesa->count() }}</strong> da correggere</span></p>
            <ul class="corso-lavori">
                @foreach ($alunni as $a)
                    @php
                        $c = $consegne[$a->id] ?? null;
                        $s = in_array($stati[$a->id], ['bozza', 'da_fare'], true) ? 'da_fare' : $stati[$a->id];
                        $migliore = $elemento->tipo === 'quiz' ? $quiz->migliore($tentativi[$a->id] ?? collect()) : null;
                    @endphp
                    <li><a href="{{ route('corsi.correggi', [$elemento, $a]) }}"><span class="corso-lavoro-nome">{{ $a->nominativo }}</span>
                        @if ($migliore)<small>{{ \App\Services\CorrezioneQuiz::cifre($migliore->punti) }} su {{ \App\Services\CorrezioneQuiz::cifre($quiz->massimo($elemento)) }}{{ $migliore->corretto() ? '' : ', risposte da leggere' }}</small>@elseif ($c?->consegnata_il)<small>{{ $c->consegnata_il->format('d/m H:i') }}</small>@endif
                        @if ($c?->voto !== null)<span class="voto voto-{{ $c->colore }}">{{ $c->voto_testo }}</span>@endif
                        @include('corsi.stato', ['stato' => $s])
                        @if ($c?->voto_id)<span class="stato corso-stato-registro">{{ $c->votoDiverso() ? 'Diverso nel registro' : 'Nel registro' }}</span>@endif</a></li>
                @endforeach
            </ul>
        </x-scheda>
        @if ($cattedra && ($daRiportare || $diversi))
            <x-modale id="modale-registro" titolo="Riporta nel registro" :azione="route('corsi.registro', $elemento)" salva="Riporta">
                <p class="col-12">@if ($daRiportare)I voti nuovi ({{ $daRiportare }}) entrano nel registro della classe con questi dati. @endif @if ($diversi)I voti già riportati e poi cambiati ({{ $diversi }}) si aggiornano, tenendo tipo, data e peso.@endif</p>
                <x-scelta nome="tipo" etichetta="Tipo" :opzioni="config('registro.tipi_voto')" valore="scritto" /><x-campo nome="data" etichetta="Data" tipo="date" :valore="min(today(), $elemento->scadenza ?? today())" required />
                <x-campo nome="peso" etichetta="Peso %" tipo="number" min="0" max="100" valore="100" required /><x-campo nome="descrizione" etichetta="Descrizione" :valore="$elemento->titolo" maxlength="255" />
                <x-spunta nome="commento" etichetta="Riporta anche il giudizio, visibile alla famiglia" :valore="true" col="col-12" />
            </x-modale>
        @endif
        @if ($gestisce && ! $cattedra && ! $corso->libero())<p class="small text-secondary">I voti nel registro li riporta il docente titolare della materia.</p>@endif
    @endif
</x-corso>
