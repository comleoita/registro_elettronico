@use('App\Models\Consultazione')
@php($modifica = $c->exists)
<x-layout :titolo="$modifica ? 'Modifica la bozza' : 'Nuova consultazione'" :percorso="['Consultazioni' => route('moduli.consultazioni.index')]">
    <form method="post" action="{{ $modifica ? route('moduli.consultazioni.update', $c) : route('moduli.consultazioni.store') }}">@csrf @if ($modifica) @method('put') @endif
        <x-scheda titolo="Presentazione"><div class="row"><x-campo nome="titolo" etichetta="Titolo" :valore="$c->titolo" maxlength="150" col="col-12" required /><x-area nome="descrizione" etichetta="Testo introduttivo" :valore="$c->descrizione" righe="5" data-editor="breve" />
            <x-campo nome="apre" etichetta="Si apre il" tipo="date" :valore="$c->apre" col="col-6 col-md-3" required /><x-campo nome="chiude" etichetta="Si chiude il" tipo="date" :valore="$c->chiude" col="col-6 col-md-3" required /></div></x-scheda>
        <x-scheda titolo="Destinatari"><div class="row"><fieldset class="col-12 domanda"><legend>A chi è rivolta *</legend><div class="scala">@foreach (Consultazione::RUOLI as $k => $n)<label><input type="checkbox" name="ruoli[]" value="{{ $k }}" @checked(in_array($k, old('ruoli', $c->ruoli), true))> <span>{{ $n }}</span></label>@endforeach</div></fieldset></div>
            <div data-gruppo-caselle><p class="mb-1"><strong>Classi</strong> <small class="text-secondary">Nessuna scelta: tutta la scuola.</small> <button type="button" class="btn btn-link btn-xs p-0" data-tutti>Tutte</button></p><div class="scelta-alunni">@foreach ($classi as $x)<label><input type="checkbox" name="classi[]" value="{{ $x->id }}" @checked(in_array((string) $x->id, array_map('strval', old('classi', $c->classi)), true))> {{ $x->nome }}</label>@endforeach</div></div></x-scheda>
        <x-scheda titolo="Risposte ed esiti"><div class="row"><fieldset class="col-12 domanda"><legend>Come si risponde</legend>
                <label><input type="radio" name="anonima" value="1" @checked((string) old('anonima', (int) $c->anonima) === '1')> <span>In forma anonima: nessuno può sapere chi ha risposto che cosa. Gli esiti compaiono dopo la chiusura e solo con almeno {{ Consultazione::sogliaScuola() }} risposte.</span></label>
                <label><input type="radio" name="anonima" value="0" @checked((string) old('anonima', (int) $c->anonima) === '0')> <span>Con il nome: la scuola vede le risposte di ciascuno.</span></label></fieldset>
            <x-spunta nome="per_classe" etichetta="Mostra alla scuola gli esiti anche per classe" :valore="old('titolo') !== null ? old('per_classe') : $c->per_classe" col="col-12" /><p class="small text-secondary">Se è anonima, le classi con poche risposte vengono unite. Chi ha più figli conta nella classe del primo.</p>
            <x-spunta nome="esiti_pubblici" etichetta="Dopo la chiusura mostra i totali anche ai destinatari" :valore="old('titolo') !== null ? old('esiti_pubblici') : $c->esiti_pubblici" col="col-12" /></div></x-scheda>
        <x-scheda titolo="Domande">@include('moduli.costruttore', ['nome' => 'domande', 'campi' => $c->domande, 'tipi' => \App\Support\Campi::CONSULTAZIONE])</x-scheda>
        <button class="btn btn-primary">Salva la bozza</button>
    </form>
</x-layout>
