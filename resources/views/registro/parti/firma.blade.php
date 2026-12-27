@php
    $seguiti = $cattedre->filter->sostegno()->flatMap->alunniSeguiti->unique('id');
    $tipi = ['ordinaria' => 'Ordinaria', 'compresenza' => 'Compresenza', 'sostituzione' => 'In sostituzione'];
    $tipi = $cattedre->isEmpty() ? ['sostituzione' => 'In sostituzione'] : ($cattedre->contains->sostegno() ? ['sostegno' => 'Sostegno'] + $tipi : $tipi);
@endphp
<x-modale id="modale-firma" titolo="Firma la lezione" :azione="route('registro.firma', $classe)" salva="Firma" larga>
    <input type="hidden" name="data" value="{{ $g }}">
    <x-scelta nome="ora" etichetta="Ora" :opzioni="$numeri" :valore="$prossima" col="col-6 col-md-3" /><x-scelta nome="ore" etichetta="Durata" :opzioni="[1 => '1 ora', 2 => '2 ore', 3 => '3 ore']" col="col-6 col-md-3" />
    <x-scelta nome="tipo" etichetta="Tipo di firma" :opzioni="$tipi" col="col-md-6" />
    <x-scelta nome="materia_id" etichetta="Materia" :opzioni="$cattedre->isEmpty() ? $materie->pluck('nome', 'id') : $cattedre->pluck('materia.nome', 'materia_id')" :vuoto="$cattedre->isEmpty() ? 'Nessuna (sorveglianza)' : null" col="col-12" />
    @if ($classe->articolata() && ($cattedre->isEmpty() || $cattedre->whereNotNull('gruppo_id')->isNotEmpty()))<x-scelta nome="gruppo_id" etichetta="Gruppo" :opzioni="$classe->gruppi->pluck('nome', 'id')" :valore="$cattedre->reject->civica()->pluck('gruppo_id')->unique()->count() === 1 ? $cattedre->reject->civica()->first()->gruppo_id : null" vuoto="Tutta la classe" col="col-12" />@endif
    <x-area nome="argomento" etichetta="Argomento e attività svolta" :aiuto="$seguiti->isEmpty() ? null : 'Con la firma di sostegno non scrivere qui dati sugli studenti: usa i riquadri sotto.'" />
    @foreach ($seguiti as $a)<x-area :nome="'attivita['.$a->id.']'" :etichetta="'Attività di sostegno con '.$a->nominativo" righe="2" aiuto="La leggono solo i docenti dello studente e la dirigenza." /><x-spunta :nome="'visibile['.$a->id.']'" :etichetta="'Mostra anche ai genitori di '.$a->nominativo" col="col-12 mb-3" />@endforeach
    <x-spunta nome="educazione_civica" etichetta="Educazione civica" /><x-spunta nome="orientamento" etichetta="Orientamento" />
</x-modale>
