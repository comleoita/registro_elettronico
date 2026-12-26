<x-layout :titolo="'Voto di '.$voto->alunno->nominativo" :percorso="['Voti' => route('voti.index')]">
    <x-slot:azioni><x-azione :url="route('voti.destroy', $voto)" metodo="delete" conferma="Eliminare il voto? L'operazione resta tracciata nel registro delle attività." classe="btn btn-outline-danger btn-sm">Elimina</x-azione></x-slot:azioni>
    <x-scheda :titolo="$voto->materia->nome"><form method="post" action="{{ route('voti.update', $voto) }}">@csrf @method('put')<div class="row">
        @if ($voto->aGiudizio())<x-scelta nome="voto" etichetta="Giudizio" :opzioni="\App\Support\Valutazione::scala($voto->classe->ordine, $voto->materia->tipo) + config('registro.codici_voto')" :valore="$voto->da_correggere" col="col-md-3" />
        @else<x-campo nome="voto" etichetta="Voto" :valore="$voto->testo" maxlength="5" col="col-md-3" required />@endif
        <x-campo nome="data" etichetta="Data" tipo="date" :valore="$voto->data" col="col-md-3" required /><x-scelta nome="tipo" etichetta="Tipo" :opzioni="config('registro.tipi_voto')" :valore="$voto->tipo" col="col-md-3" /><x-campo nome="peso" etichetta="Peso %" tipo="number" min="0" max="100" :valore="$voto->peso" col="col-md-3" required />
        <x-campo nome="descrizione" etichetta="Prova o argomento" :valore="$voto->descrizione" col="col-12" /><x-area nome="commento" etichetta="Nota per la famiglia" :valore="$voto->commento" /><x-area nome="nota_interna" etichetta="Nota interna" :valore="$voto->nota_interna" /><x-spunta nome="recuperato" etichetta="Voto recuperato: resta visibile ma non fa media" :valore="$voto->recuperato" col="col-12 mb-3" />
    </div><button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>
</x-layout>
