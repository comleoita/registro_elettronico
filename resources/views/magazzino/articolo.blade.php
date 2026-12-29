@use('App\Models\Magazzino\Movimento')
<x-layout :titolo="$a->nome" :percorso="['Magazzino' => route('magazzino.index'), 'Materiale di consumo' => route('magazzino.articoli.index')]">
    <x-slot:azioni><button type="button" class="btn btn-primary btn-sm" data-modale="#modale-carico">Carica</button> <button type="button" class="btn btn-primary btn-sm" data-modale="#modale-scarico">Scarica</button> <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-rettifica">Conteggio</button> <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-articolo">Modifica</button></x-slot:azioni>
    @if (! $a->attivo)<div class="alert alert-warning">Questo articolo non è più in uso.</div>@endif
    @if ($a->sottoScorta())<div class="alert alert-warning">Sotto scorta: il minimo è {{ $a->scorta_minima }}.</div>@endif
    <div class="numeri"><div><strong>{{ $a->giacenza }}</strong>{{ $a->unita }} in magazzino</div></div>
    <x-scheda titolo="Dati"><dl class="row mb-0">
        <dt class="col-sm-3">Categoria</dt><dd class="col-sm-9">{{ $a->categoria ?? '-' }}</dd><dt class="col-sm-3">Scorta minima</dt><dd class="col-sm-9">{{ $a->scorta_minima ?: 'Nessuna' }}</dd>
        <dt class="col-sm-3">Dove si trova</dt><dd class="col-sm-9">{{ $a->posto ?? '-' }}</dd><dt class="col-sm-3">Codice a barre</dt><dd class="col-sm-9">{{ $a->codice_barre ?? '-' }}</dd>
        <dt class="col-sm-3">Si può chiedere</dt><dd class="col-sm-9 mb-0">{{ $a->richiedibile ? 'Sì' : 'No' }}</dd>
    </dl></x-scheda>
    <x-scheda titolo="Movimenti">@include('magazzino.movimenti-tabella', ['articolo' => false])</x-scheda>
    @if ($eliminabile)<x-azione :url="route('magazzino.articoli.destroy', $a)" metodo="delete" conferma="Eliminare l'articolo?" classe="btn btn-outline-danger btn-sm">Elimina l'articolo</x-azione>@endif
    @include('magazzino.movimenti-modali')
    <x-modale id="modale-rettifica" titolo="Conteggio" :azione="route('magazzino.articoli.rettifica', $a)" salva="Registra il conteggio"><p class="col-12">In giacenza ne risultano <strong>{{ $a->giacenza }}</strong> ({{ $a->unita }}). Scrivi quanti ne hai contati: la differenza resta nel giornale.</p><input type="hidden" name="vista" value="{{ $a->giacenza }}"><x-campo nome="contati" etichetta="Quantità contata" tipo="number" inputmode="numeric" min="0" step="1" required col="col-12" /><x-campo nome="motivo" etichetta="Motivo" maxlength="200" required col="col-12" /></x-modale>
    <x-modale id="modale-articolo" titolo="Modifica" :azione="route('magazzino.articoli.update', $a)" metodo="put" larga>@include('magazzino.articolo-campi')<x-spunta nome="richiedibile" etichetta="Docenti e personale lo possono chiedere" :valore="$a->richiedibile" col="col-12" /><x-spunta nome="attivo" etichetta="In uso" :valore="$a->attivo" col="col-12" aiuto="Togli la spunta se la scuola non lo usa più: i movimenti restano." /></x-modale>
</x-layout>
