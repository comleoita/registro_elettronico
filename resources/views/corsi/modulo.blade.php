@php
    $nuovo = ! $elemento->exists;
    $tipo = $elemento->tipo;
    $nomi = ['materiale' => ['Nuova lezione o materiale', 'Modifica'], 'compito' => ['Nuovo compito', 'Modifica compito'], 'quiz' => ['Nuovo quiz', 'Modifica quiz']];
    $momento = old('pubblica', $elemento->programmato() ? 'data' : ($nuovo ? 'ora' : 'bozza'));
    $scelti = old('destinatari', $elemento->per_tutti ? 'tutti' : 'scelti');
    $suoi = $nuovo ? collect() : $elemento->destinatari;
    $file = $nuovo ? collect() : $elemento->allegati;
@endphp
<x-corso :corso="$corso" :titolo="$nomi[$tipo][$nuovo ? 0 : 1]">
    <form method="post" action="{{ $nuovo ? route('corsi.elementi.salva', $corso) : route('corsi.elementi.aggiorna', $elemento) }}" enctype="multipart/form-data" class="corso-modulo">@csrf @unless ($nuovo) @method('put') @endunless
        <input type="hidden" name="tipo" value="{{ $tipo }}">
        <x-scheda><div class="row">
            <x-campo nome="titolo" etichetta="Titolo" :valore="$elemento->titolo" col="col-12" maxlength="160" required />
            <x-area nome="testo" :etichetta="$tipo === 'materiale' ? 'Testo' : 'Istruzioni'" :valore="$elemento->testo" righe="8" data-editor="breve" />
            <x-campo nome="link" etichetta="Link o video" tipo="url" :valore="$elemento->link" placeholder="https://" />
            <div class="col-md-6 mb-4"><label for="file-elemento">File (massimo 10 MB ciascuno)</label><input class="form-control" type="file" id="file-elemento" name="allegati[]" multiple></div>
            @if ($file->isNotEmpty())<div class="col-12 mb-3">@include('corsi.file', ['file' => $file, 'togli' => true])</div>@endif
            <x-scelta nome="argomento_id" etichetta="Argomento" :opzioni="$argomenti->pluck('titolo', 'id')" :valore="$elemento->argomento_id" vuoto="Nessuno" />
            <x-campo nome="nuovo_argomento" etichetta="oppure un argomento nuovo" maxlength="120" />
            @if ($materiali->isNotEmpty())<x-scelta nome="materiale_id" etichetta="Collega un materiale già condiviso nel registro" :opzioni="$materiali->mapWithKeys(fn ($m) => [$m->id => $m->titolo.' - '.$m->classe->nome])" :valore="$elemento->materiale_id" vuoto="Nessuno" />@endif
        </div></x-scheda>

        @if ($tipo !== 'materiale')
            <x-scheda titolo="Consegna"><div class="row">
                <x-campo nome="scadenza" etichetta="Scadenza" tipo="datetime-local" :valore="$elemento->scadenza?->format('Y-m-d\TH:i')" />
                <x-scelta nome="agenda" etichetta="Agenda della classe" :opzioni="['compito' => 'Scrivi come compito', 'verifica' => 'Scrivi come verifica']" :valore="$elemento->agenda" vuoto="Non scrivere" aiuto="Compare da sola alla scadenza, se è per tutto il corso." />
                @if ($tipo === 'compito')<x-spunta nome="da_consegnare" etichetta="Gli studenti consegnano qui" :valore="old('titolo') !== null ? old('da_consegnare') : $elemento->da_consegnare" />@endif
                <x-spunta nome="ritardi" etichetta="Si può consegnare anche in ritardo" :valore="old('titolo') !== null ? old('ritardi') : $elemento->ritardi" />
                @if ($tipo === 'compito' && ($griglie->isNotEmpty() || $elemento->griglia))
                    <x-scelta nome="griglia_id" etichetta="Griglia di valutazione" :opzioni="($elemento->griglia ? ['attuale' => $elemento->griglia['nome'].' (in uso)'] : []) + $griglie->pluck('nome', 'id')->all()" :valore="$elemento->griglia ? 'attuale' : null" vuoto="Nessuna" />
                @endif
            </div></x-scheda>
        @endif
        @if ($tipo === 'quiz')
            <x-scheda titolo="Regole del quiz"><div class="row">
                <x-campo nome="quiz[durata]" etichetta="Tempo massimo in minuti" tipo="number" min="1" max="600" :valore="$elemento->regola('durata')" aiuto="Vuoto: senza limite." />
                <x-campo nome="quiz[tentativi]" etichetta="Tentativi" tipo="number" min="1" max="20" :valore="($elemento->quiz ?? [])['tentativi'] ?? null" aiuto="Vuoto: senza limite. Vale il migliore." />
                <x-scelta nome="quiz[risultati]" etichetta="Quando si vedono i risultati" :opzioni="\App\Models\Corsi\Elemento::RISULTATI" :valore="$elemento->regola('risultati')" />
                <div class="col-md-6"><x-spunta nome="quiz[corrette]" etichetta="Mostra anche le risposte giuste" :valore="$elemento->regola('corrette')" col="" /><x-spunta nome="quiz[casuale]" etichetta="Ordine casuale di domande e risposte" :valore="$elemento->regola('casuale')" col="" /></div>
            </div></x-scheda>
        @endif

        <x-scheda titolo="A chi"><div class="corso-radio" data-svela>
            <label><input type="radio" name="destinatari" value="tutti" @checked($scelti === 'tutti')> Tutto il corso</label>
            <label><input type="radio" name="destinatari" value="scelti" @checked($scelti === 'scelti')> Solo alcuni</label>
            <div data-se="scelti">
                @if ($gruppi->isNotEmpty())<p class="fw-bold mb-1">Gruppi</p><div class="corso-scelta-alunni mb-3">@foreach ($gruppi as $g)<label><input type="checkbox" name="gruppi[]" value="{{ $g->id }}" @checked(in_array($g->id, (array) old('gruppi', $suoi->pluck('gruppo_id')->all())))> {{ $g->nome }}</label>@endforeach</div>@endif
                <p class="fw-bold mb-1">Studenti</p><div class="corso-scelta-alunni">@foreach ($alunni as $a)<label><input type="checkbox" name="alunni[]" value="{{ $a->id }}" @checked(in_array($a->id, (array) old('alunni', $suoi->pluck('alunno_id')->all())))> {{ $a->nominativo }}</label>@endforeach</div>
                <p class="form-text">Gli altri non lo vedono e in agenda non compare.</p>
            </div>
        </div></x-scheda>

        @if ($tipo !== 'quiz' && ! $elemento->pubblicato())
            <x-scheda titolo="Quando"><div class="corso-radio" data-svela>
                @foreach (['ora' => 'Pubblica subito', 'data' => 'Programma', 'bozza' => 'Salva come bozza'] as $k => $n)<label><input type="radio" name="pubblica" value="{{ $k }}" @checked($momento === $k)> {{ $n }}</label>@endforeach
                <div data-se="data" class="row"><x-campo nome="pubblica_il" etichetta="Pubblica il" tipo="datetime-local" :valore="$elemento->programmato() ? $elemento->pubblicato_il->format('Y-m-d\TH:i') : null" /></div>
            </div></x-scheda>
        @endif
        <button class="btn btn-primary">{{ $nuovo && $tipo === 'quiz' ? 'Avanti: le domande' : 'Salva' }}</button>
        <a class="btn btn-outline-primary" href="{{ $nuovo ? route('corsi.show', $corso) : route('corsi.elementi.show', $elemento) }}">Annulla</a>
    </form>
</x-corso>
