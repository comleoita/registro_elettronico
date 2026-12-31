@use('App\Models\Scioperi\Sciopero')
<x-layout :titolo="$s->exists ? 'Modifica: '.$s->nome : 'Nuovo sciopero'" :percorso="['Scioperi' => route('scioperi.index')]">
    <form method="post" action="{{ $s->exists ? route('scioperi.update', $s) : route('scioperi.store') }}">@csrf @if ($s->exists)@method('put')@endif
        <x-scheda titolo="Lo sciopero"><div class="row">
            <x-campo nome="data" etichetta="Giorno" tipo="date" :valore="$s->data" col="col-md-4" aiuto="Per due giorni di fila crea due schede." required />
            <x-scelta nome="durata" etichetta="Durata" :opzioni="Sciopero::DURATE" :valore="$s->durata" col="col-md-4" />
            <x-scelta nome="personale" etichetta="Personale" :opzioni="Sciopero::PERSONALE" :valore="$s->personale" col="col-md-4" />
            <x-area nome="sigle" etichetta="Sindacati che hanno proclamato lo sciopero" :valore="$s->sigle" righe="2" aiuto="Uno per riga." required />
            <x-area nome="motivazioni" etichetta="Motivazioni" :valore="$s->motivazioni" righe="3" />
        </div></x-scheda>
        <x-scheda titolo="Informazioni per le famiglie"><p>L'accordo del 2 dicembre 2020 le chiede nell'avviso alle famiglie. Le prime due si trovano nella nota del Ministero e sul sito dell'ARAN.</p><div class="row">
            <x-area nome="rappresentativita" etichetta="Rappresentatività nazionale dei sindacati" :valore="$s->rappresentativita" righe="2" />
            <x-area nome="voti_rsu" etichetta="Voti ottenuti in questa scuola nell'ultima elezione della RSU" :valore="$s->voti_rsu" righe="2" />
            <x-area nome="precedenti" etichetta="Adesioni precedenti non presenti nel registro" :valore="$s->precedenti" righe="2" aiuto="Quest'anno e l'anno scorso. Gli scioperi già chiusi qui si aggiungono da soli." />
            <x-area nome="servizi" etichetta="Servizi garantiti quel giorno" :valore="$s->servizi" righe="2" />
        </div></x-scheda>
        <x-scheda titolo="Regole"><div class="row">
            <x-campo nome="risposte_entro" etichetta="Risposte del personale entro" tipo="date" :valore="$s->risposte_entro" aiuto="Vuoto: quattro giorni dopo l'invito." />
            <x-scelta nome="assenze_alunni" etichetta="Assenze degli alunni in quel giorno" :opzioni="Sciopero::ASSENZE" :valore="$s->assenze_alunni" aiuto="Le norme non lo stabiliscono: decide la scuola." />
        </div></x-scheda>
        <button class="btn btn-primary">Salva</button>
    </form>
</x-layout>
