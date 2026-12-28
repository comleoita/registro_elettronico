<x-layout titolo="Aule per materia (DADA)" :percorso="['Aule e spazi' => route('aule.index')]">
    <p>Le aule sono delle materie e le classi si spostano. Puoi farlo per tutta la scuola, solo per certi anni o solo per alcune classi. L'aula di ogni ora la sceglie la <a href="{{ route('orario.generatore') }}">generazione dell'orario</a>.</p>
    <x-scheda titolo="Come funziona nella tua scuola"><form method="post" action="{{ route('aule.dada.attiva') }}">@csrf @method('put')<div class="row">
        <x-spunta nome="attiva" etichetta="Usa le aule per materia" :valore="impostazione('dada_attiva') === '1'" col="col-md-6 mb-3" />
        <x-spunta nome="ripiego" etichetta="Se sono piene, fai lezione nell'aula della classe" :valore="impostazione('dada_ripiego', '1') === '1'" col="col-md-6 mb-3" aiuto="Senza questa scelta le aule per materia devono bastare per tutte le ore." /></div><button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>
    <x-pannello titolo="Dedica delle aule" :aperto="$gruppi->isEmpty()"><form method="post" action="{{ route('aule.dada.salva') }}">@csrf<div class="row">
        <x-scelta nome="aule[]" etichetta="Aule" :opzioni="$aule" multiple size="8" required col="col-md-4" aiuto="Ctrl o Cmd per più di una." />
        <x-scelta nome="materie[]" etichetta="Materie" :opzioni="$materie" multiple size="8" required col="col-md-4" aiuto="Più materie possono usare le stesse aule." />
        <x-scelta nome="chi[]" etichetta="Classi che ci vanno" :opzioni="$classi" valore="*" multiple size="8" required col="col-md-4" aiuto="Anno e percorso valgono insieme: per esempio le prime dei licei." />
        <x-spunta nome="libera" etichetta="Togli le classi da queste aule" col="col-12 mb-3" aiuto="Un'aula dedicata non può essere anche l'aula fissa di una classe." /></div><button class="btn btn-primary btn-sm">Salva</button></form></x-pannello>
    @if ($controlli->isNotEmpty())<x-scheda titolo="Da controllare"><ul class="mb-0">@foreach ($controlli as $c)<li>@if ($c[0] === 'errore')<strong>Da risolvere:</strong> @endif{{ $c[1] }}</li>@endforeach</ul></x-scheda>@endif
    @if ($carico)<x-scheda titolo="Le aule bastano?"><x-tabella :colonne="['Materie', 'Aule', 'Ore da fare', 'Ore disponibili', 'Aule minime']">
        @foreach ($carico as $g)<tr><th scope="row">{{ implode(', ', $g['materie']) }}</th><td>{{ collect($g['aule'])->map(fn ($a) => $nomi[$a])->join(', ') ?: 'Nessuna abbastanza grande' }}</td><td>{{ $g['ore'] }}</td><td>{{ $g['utili'] }}</td><td>{{ $g['minimo'] }}</td></tr>@endforeach</x-tabella></x-scheda>@endif
    <x-scheda titolo="Aule dedicate"><x-tabella :colonne="['Aula', 'Materie e classi', '']" vuoto="Nessuna aula dedicata a una materia.">
        @foreach ($gruppi as $id => $g)<tr><th scope="row">{{ $g[0]->aula->nome }}</th><td>@foreach ($g as $a)<div>{{ $a->materia->nome }}: {{ lcfirst(\App\Services\Aule\Selezione::nomi($a->chi, $classi)) }}</div>@endforeach</td><td><x-azione :url="route('aule.dada.elimina', $id)" metodo="delete" conferma="Quest'aula non sarà più dedicata a una materia. Continuare?" classe="btn btn-outline-danger btn-xs">Togli</x-azione></td></tr>@endforeach
    </x-tabella></x-scheda>
</x-layout>
