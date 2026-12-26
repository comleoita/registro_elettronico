@use('App\Models\Autorizzazione')
@php($modifica = $a->exists)
<x-layout :titolo="$modifica ? 'Modifica la bozza' : 'Nuova gita o iniziativa'" :percorso="['Gite e autorizzazioni' => route('moduli.autorizzazioni.index')]">
    @if (! $modifica && $modelli->count() > 1)<form class="row"><x-scelta nome="modello" etichetta="Testo di partenza" :opzioni="$modelli" :valore="request('modello')" data-invia /></form>@endif
    <form method="post" action="{{ $modifica ? route('moduli.autorizzazioni.update', $a) : route('moduli.autorizzazioni.store') }}" enctype="multipart/form-data">@csrf @if ($modifica) @method('put') @endif
        <x-scheda titolo="Iniziativa"><div class="row">
            <x-scelta nome="tipo" etichetta="Tipo" :opzioni="Autorizzazione::TIPI" :valore="$a->tipo" col="col-md-4" required /><x-campo nome="titolo" etichetta="Titolo" :valore="$a->titolo" maxlength="150" col="col-md-8" required />
            <x-campo nome="dal" etichetta="Data" tipo="date" :valore="$a->dal" col="col-6 col-md-3" required /><x-campo nome="al" etichetta="Fino al" tipo="date" :valore="$a->al" col="col-6 col-md-3" aiuto="Vuoto: un solo giorno." /><x-campo nome="inizio" etichetta="Dalle" tipo="time" :valore="$a->inizio" col="col-6 col-md-3" /><x-campo nome="fine" etichetta="Alle" tipo="time" :valore="$a->fine" col="col-6 col-md-3" />
            <x-campo nome="luogo" etichetta="Luogo" :valore="$a->luogo" maxlength="150" /><x-campo nome="costo" etichetta="Costo in euro" tipo="number" step="0.01" min="0" :valore="$a->costo" col="col-md-3" aiuto="Solo informativo." /><x-campo nome="scadenza" etichetta="Rispondere entro" tipo="date" :valore="$a->scadenza" col="col-md-3" required />
            <x-scelta nome="accompagnatori[]" etichetta="Accompagnatori" :opzioni="$docenti" :valore="$modifica ? $a->accompagnatori->pluck('id')->all() : []" multiple size="7" /><x-campo nome="altri_accompagnatori" etichetta="Altri accompagnatori" :valore="$a->altri_accompagnatori" maxlength="300" />
        </div></x-scheda>
        <x-scheda titolo="Studenti coinvolti"><div data-gruppo-caselle><p class="mb-1"><strong>Classi</strong>@if ($classi->count() > 1) <button type="button" class="btn btn-link btn-xs p-0" data-tutti>Tutte le classi</button>@endif</p><div class="scelta-alunni mb-4">@foreach ($classi as $c)<label><input type="checkbox" name="classi[]" value="{{ $c->id }}" @checked(in_array((string) $c->id, array_map('strval', old('classi', $a->classi)), true))> {{ $c->nome }}</label>@endforeach</div></div>
            <div class="row"><x-scelta nome="singoli[]" etichetta="Singoli studenti, oltre alle classi scelte" :opzioni="$studenti" :valore="$a->singoli" multiple size="8" col="col-12" /></div></x-scheda>
        <x-scheda titolo="Testo per le famiglie"><div class="row"><x-area nome="testo" etichetta="Testo" :valore="$a->testo" righe="14" required data-editor />
            <div class="col-12"><details class="mb-4"><summary>Dati inseriti da soli</summary><p class="small mt-2">Le parole fra parentesi quadre vengono sostituite con i dati dell'iniziativa e dello studente.</p><ul class="segnaposto">@foreach (\App\Models\Modello::segnaposto('autorizzazione') as $k => $n)<li><code>[{{ $k }}]</code> {{ $n }}</li>@endforeach</ul></details></div>
            <div class="col-12"><label for="allegati">Allegati (massimo 10 MB ciascuno)</label><input class="form-control" type="file" id="allegati" name="allegati[]" multiple>@if ($modifica && $a->allegati->isNotEmpty())<small class="d-block">Già allegati: {{ $a->allegati->pluck('nome')->join(', ') }}</small>@endif</div></div></x-scheda>
        <button class="btn btn-primary">Salva la bozza</button>
    </form>
</x-layout>
