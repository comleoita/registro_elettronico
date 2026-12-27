@if ($gestisce)
<x-modale id="modale-definitivo" titolo="Voto" :azione="route('scrutini.show', $scrutinio)" metodo="put">
    <p class="col-12" data-testo="nota"></p>
    <x-scelta nome="definitivo" etichetta="Voto definitivo" :opzioni="\App\Support\Valutazione::scala($scrutinio->classe->ordine)" vuoto="Da assegnare" /><x-campo nome="ore_assenza" etichetta="Ore di assenza" tipo="number" min="0" max="999" />
    <x-spunta nome="aiuto" etichetta="6 raggiunto con lieve aiuto (6*)" col="col-12 mb-3" />
    <x-spunta nome="non_classificato" etichetta="Non classificato" col="col-12 mb-4" />
    <x-scelta nome="recupero" etichetta="Recupero" :opzioni="config('registro.tipi_recupero')" vuoto="Nessuno" col="col-12" />@if ($scrutinio->differibile())<x-scelta nome="prova" etichetta="Prova di recupero, se il giudizio è sospeso" :opzioni="config('registro.tipi_prova')" vuoto="Da scegliere" col="col-12" />@endif<x-area nome="carenze" etichetta="Carenze" />
</x-modale>
<x-modale id="modale-comportamento" titolo="Comportamento" :azione="route('scrutini.show', $scrutinio)" metodo="put">
    <x-scelta nome="comportamento" etichetta="Comportamento" :opzioni="\App\Support\Valutazione::scala($scrutinio->classe->ordine)" vuoto="Da assegnare" col="col-12" /><x-area nome="giudizio_comportamento" etichetta="Motivazione" />
</x-modale>
@else
<x-modale id="modale-proposta" titolo="Voto proposto" :azione="route('scrutini.show', $scrutinio)" metodo="put">
    <p class="col-12">La proposta passa al Consiglio di classe, che assegna il voto definitivo.</p>
    <x-scelta nome="proposto" etichetta="Voto proposto" :opzioni="\App\Support\Valutazione::scala($scrutinio->classe->ordine)" vuoto="Da proporre" /><x-campo nome="ore_assenza" etichetta="Ore di assenza" tipo="number" min="0" max="999" />
    <x-spunta nome="aiuto" etichetta="6 raggiunto con lieve aiuto (6*)" col="col-12 mb-3" />
    <x-scelta nome="recupero" etichetta="Recupero" :opzioni="config('registro.tipi_recupero')" vuoto="Nessuno" col="col-12" />@if ($scrutinio->differibile())<x-scelta nome="prova" etichetta="Prova di recupero, se il giudizio è sospeso" :opzioni="config('registro.tipi_prova')" vuoto="Da scegliere" col="col-12" />@endif<x-area nome="carenze" etichetta="Carenze" />
</x-modale>
@endif
