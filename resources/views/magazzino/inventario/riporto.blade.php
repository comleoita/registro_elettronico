@use('App\Models\Inventario\Registro')
<x-layout titolo="Riporta un inventario" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index')]">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.riporto.modello', 'xlsx') }}">Modello Excel</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.riporto.modello', 'csv') }}">Modello CSV</a></x-slot:azioni>
    <p>Per la scuola che tiene già un inventario altrove: si riportano i beni con i loro numeri. Si può fare solo in un registro ancora vuoto.</p>
    <x-scheda titolo="Il file"><form method="post" action="{{ route('magazzino.inventario.riporto.anteprima') }}" enctype="multipart/form-data">@csrf<div class="row">
        <x-scelta nome="categoria" etichetta="Inventario" :opzioni="Registro::CATEGORIE" valore="mobili" required /><x-campo nome="data" etichetta="Data del riporto" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" required />
        <x-campo nome="concedente" etichetta="Ente concedente (solo per beni di altri)" maxlength="150" /><x-campo nome="titolo_concessione" etichetta="Atto di concessione" maxlength="200" />
        <div class="col-12 mb-4"><label class="form-label" for="file-riporto">File Excel o CSV *</label><input type="file" id="file-riporto" name="file" accept=".csv,.txt,.xlsx,.xls" required class="form-control"></div>
    </div><button class="btn btn-primary btn-sm">Controlla il file</button></form></x-scheda>
</x-layout>
