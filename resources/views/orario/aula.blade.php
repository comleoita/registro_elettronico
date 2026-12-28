<div class="row">
    <x-campo nome="nome" etichetta="Nome" :valore="$a?->nome" maxlength="60" required /><x-scelta nome="tipo" etichetta="Tipo" :opzioni="config('registro.tipi_aula')" :valore="$a?->tipo" />
    <x-campo nome="posti" etichetta="Posti (alunni)" tipo="number" min="1" :valore="$a?->posti" col="col-md-4" aiuto="Vuoto: nessun limite." /><x-campo nome="classi_insieme" etichetta="Classi insieme" tipo="number" min="1" max="10" :valore="$a?->classi_insieme ?? 1" col="col-md-4" required aiuto="Ad esempio 2 per una palestra doppia." /><x-scelta nome="sede" etichetta="Plesso" :opzioni="$plessi" :valore="$a?->sede" vuoto="Non indicato" col="col-md-4" />
    <x-scelta nome="materie[]" etichetta="Materie che usano il laboratorio o la palestra" :opzioni="$materie" :valore="$a?->materie->pluck('id')->all()" multiple size="6" /><x-scelta nome="classi[]" etichetta="Classi che fanno lezione in quest'aula" :opzioni="$classi" :valore="$a?->classi->pluck('id')->all()" multiple size="6" />
    @if ($a)<x-spunta nome="attiva" etichetta="In uso" :valore="$a->attiva" />@endif
</div><button class="btn btn-primary btn-sm">Salva</button>
