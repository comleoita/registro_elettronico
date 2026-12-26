<x-layout titolo="Modifica evento" :percorso="['Agenda' => route('agenda.index')]">
    <x-slot:azioni><x-azione :url="route('agenda.destroy', $evento)" metodo="delete" conferma="Eliminare l'evento?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione></x-slot:azioni>
    <x-scheda :titolo="etichetta('tipi_evento', $evento->tipo).' - '.$evento->classe->nome.' '.$evento->materia_gruppo"><form method="post" action="{{ route('agenda.update', $evento) }}">@csrf @method('put')<div class="row">
        <x-campo nome="titolo" etichetta="Titolo" :valore="$evento->titolo" required /><x-campo nome="data" etichetta="Data" tipo="date" :valore="$evento->data" col="col-md-3" required /><x-campo nome="ora" etichetta="Ora di lezione" tipo="number" min="1" max="10" :valore="$evento->ora" col="col-md-3" /><x-area nome="descrizione" etichetta="Descrizione" :valore="$evento->descrizione" righe="6" data-editor="breve" />
    </div><button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>
</x-layout>
