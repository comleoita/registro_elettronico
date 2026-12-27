<x-layout titolo="Cattedre">
    <x-slot:azioni><x-esporta rotta="cattedre.esporta" /></x-slot:azioni>
    <x-pannello titolo="Assegna una cattedra"><form method="post" action="{{ route('cattedre.store') }}">@csrf<div class="row">
        <x-scelta nome="classi[]" etichetta="Classi" :opzioni="\App\Models\GruppoClasse::opzioni($classi)" multiple size="6" required aiuto="Ctrl o Cmd per sceglierne più di una. Le materie si adeguano al quadro orario." />
        <div class="col-md-6"><div class="row"><x-scelta nome="docente_id" etichetta="Docente" :opzioni="$docenti->mapWithKeys(fn ($d) => [$d->id => $d->nominativo.($d->classeConcorso ? ' ('.$d->classeConcorso->codice.')' : '')])" required col="col-12" />
            <div class="col-12"><div class="form-group"><div class="select-wrapper"><label class="active" for="materia">Materia *</label><select name="materia_id" id="materia" required data-quadri="{{ $quadri->toJson() }}">@foreach ($materie as $m)<option value="{{ $m->id }}" data-nome="{{ $m->nome }}" data-tipo="{{ $m->tipo }}" @selected((int) old('materia_id') === $m->id)>{{ $m->nome }}</option>@endforeach</select><small class="form-text" data-ammesse></small></div></div></div></div></div>
        <div class="col-md-6"><div class="row">
            <x-scelta nome="classe_concorso_id" etichetta="Classe di concorso" :opzioni="$concorso->pluck('etichetta', 'id')" vuoto="Quella del docente" col="col-12" />
            <x-scelta nome="tipo" etichetta="Tipo" :opzioni="config('registro.tipi_cattedra')" /><x-campo nome="ore_settimanali" etichetta="Ore per classe" tipo="number" min="1" max="24" valore="2" required />
        </div></div>
        <x-campo nome="dal" etichetta="Dal (vuoto: tutto l'anno)" tipo="date" /><x-campo nome="al" etichetta="Al" tipo="date" />
    </div><button class="btn btn-primary btn-sm">Assegna</button></form></x-pannello>
    <form class="row">
        <x-scelta nome="docente" etichetta="Docente" :opzioni="$docenti->pluck('nominativo', 'id')" :valore="request('docente')" vuoto="Tutti" data-invia /><x-scelta nome="classe" etichetta="Classe" :opzioni="\App\Models\GruppoClasse::opzioni($classi, false)" :valore="request('classe')" vuoto="Tutte" data-invia />
    </form>
    <x-tabella :colonne="['Docente', 'Classe', 'Materia', 'Cl. conc.', 'Tipo', 'Ore', 'Supplente', '']" vuoto="Nessuna cattedra.">
        @foreach ($cattedre as $c)
            <tr><td>@if ($loop->first || $cattedre[$loop->index - 1]->docente_id !== $c->docente_id)<a href="{{ route('docenti.show', $c->docente) }}">{{ $c->docente->nominativo }}</a> <small class="text-secondary">{{ $ore[$c->docente_id] }} h</small>@endif</td><td>{{ $c->classe->nome }}</td><td>{{ $c->materia_gruppo }}@if ($c->sostegno())<br><a class="small" href="{{ route('sostegno.alunni', $c) }}">{{ $c->alunniSeguiti->isEmpty() ? 'Indica gli studenti seguiti' : 'Studenti seguiti: '.$c->alunniSeguiti->count() }}</a>@endif</td><td>{{ $c->classeConcorso?->codice }}</td><td>{{ etichetta('tipi_cattedra', $c->tipo) }}</td><td>{{ $c->ore_settimanali }}</td>
                <td>@foreach ($c->sostituzioni as $s){{ $s->supplente->nominativo }}<br>@endforeach</td><td>@if ($c->civica() && ! $c->ore_settimanali)<small class="text-secondary">Aperta a tutti i docenti della classe</small>@else<x-azione :url="route('cattedre.destroy', $c)" metodo="delete" conferma="Rimuovere la cattedra? Si perdono anche le ore in orario." classe="btn btn-link btn-xs">Rimuovi</x-azione>@endif</td></tr>
        @endforeach
    </x-tabella>
</x-layout>
