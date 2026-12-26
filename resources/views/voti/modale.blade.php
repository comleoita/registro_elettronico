<x-modale id="modale-voto" titolo="Modifica voto" :azione="route('voti.index')" metodo="put" salva="Conferma">
    <x-scelta nome="voto" etichetta="{{ isset($scala[1]) ? 'Voto' : 'Giudizio' }}" :opzioni="\App\Support\GrigliaVoti::scelte($scala)" col="col-6" /><x-campo nome="data" etichetta="Data" tipo="date" max="{{ today()->format('Y-m-d') }}" col="col-6" required />
    <x-scelta nome="tipo" etichetta="Tipo" :opzioni="config('registro.tipi_voto')" col="col-6" /><x-campo nome="peso" etichetta="Peso %" tipo="number" min="0" max="100" col="col-6" required />
    <x-spunta nome="recuperato" etichetta="Voto recuperato: resta visibile ma non fa media" col="col-12 mb-4" />
    <x-campo nome="descrizione" etichetta="Prova o argomento" col="col-12" /><x-area nome="commento" etichetta="Nota per la famiglia" righe="2" /><x-area nome="nota_interna" etichetta="Nota interna" righe="2" aiuto="La vedono solo i docenti della materia, il coordinatore e la dirigenza." />
    <x-slot:extra><form method="post" action="{{ route('voti.index') }}" class="me-auto" data-stessa-azione data-conferma="Eliminare il voto? L'operazione resta tracciata nel registro delle attività.">@csrf @method('delete')<button class="btn btn-outline-danger btn-sm">Elimina</button></form></x-slot:extra>
</x-modale>
