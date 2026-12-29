@use('App\Models\Magazzino\Movimento')
<x-layout titolo="Giornale dei movimenti" :percorso="['Magazzino' => route('magazzino.index')]">
    <x-slot:azioni><x-esporta rotta="magazzino.movimenti.esporta" /></x-slot:azioni>
    <form class="row align-items-end"><x-campo nome="q" etichetta="Articolo, fornitore o documento" :valore="request('q')" col="col-md-4" /><x-scelta nome="tipo" etichetta="Movimento" :opzioni="Movimento::TIPI" :valore="request('tipo')" vuoto="Tutti" col="col-md-2" /><x-campo nome="dal" etichetta="Dal" tipo="date" :valore="request('dal')" col="col-6 col-md-2" /><x-campo nome="al" etichetta="Al" tipo="date" :valore="request('al')" col="col-6 col-md-2" /><div class="col-md-2 mb-4"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    @include('magazzino.movimenti-tabella', ['articolo' => true])
</x-layout>
