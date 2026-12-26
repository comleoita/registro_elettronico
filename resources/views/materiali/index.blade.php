<x-layout titolo="Materiali didattici">
    <x-pannello titolo="Condividi un materiale" :aperto="$materiali->isEmpty()"><form method="post" action="{{ route('materiali.store') }}" enctype="multipart/form-data">@csrf<div class="row">
        <x-scelta nome="cattedra_id" etichetta="Classe e materia" :opzioni="$cattedre->mapWithKeys(fn ($c) => [$c->id => $c->classe->nome.' - '.$c->materia_gruppo])" required /><x-campo nome="titolo" etichetta="Titolo" required /><x-area nome="descrizione" etichetta="Descrizione" /><x-campo nome="link" etichetta="Link" tipo="url" />
        <div class="col-md-6 mb-4"><label for="mat-file">File (massimo 10 MB ciascuno)</label><input class="form-control" type="file" id="mat-file" name="allegati[]" multiple></div>
    </div><button class="btn btn-primary btn-sm">Condividi</button></form></x-pannello>
    <x-tabella :colonne="['Titolo', 'Classe e materia', 'Contenuto', '']" vuoto="Nessun materiale condiviso.">
        @foreach ($materiali as $m)<tr><td><strong>{{ $m->titolo }}</strong><br><small class="testo-libero">{{ $m->descrizione }}</small></td><td>{{ $m->classe->nome }} {{ $m->materia_gruppo }}@if ($m->materia->tipo === 'sostegno')<br><small class="text-secondary">Solo agli studenti che segui</small>@endif</td><td>@if ($m->link)<a href="{{ $m->link }}" rel="noopener noreferrer" target="_blank">Link</a><br>@endif @foreach ($m->allegati as $f)<a href="{{ route('allegati.scarica', $f) }}">{{ $f->nome }}</a><br>@endforeach</td><td><x-azione :url="route('materiali.destroy', $m)" metodo="delete" conferma="Eliminare il materiale?" classe="btn btn-link btn-xs">Elimina</x-azione></td></tr>@endforeach
    </x-tabella>{{ $materiali->links('pagine') }}
</x-layout>
