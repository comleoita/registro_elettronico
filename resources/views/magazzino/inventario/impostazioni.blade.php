<x-layout titolo="Impostazioni dell'inventario" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index')]">
    <form method="post" action="{{ route('magazzino.inventario.impostazioni.salva') }}">@csrf @method('put')
        <x-scheda titolo="Ammortamento">
            <p>Percentuale annua per categoria del bene, usata nel rinnovo degli inventari. Il registro non propone valori: li decide la scuola seguendo le linee guida del Ministero.</p>
            @forelse ($categorie as $i => $c)<div class="row align-items-center"><div class="col-7 col-md-5 mb-4">{{ $c }}<input type="hidden" name="quote[{{ $i }}][categoria]" value="{{ $c }}"></div><x-campo :nome="'quote['.$i.'][percentuale]'" etichetta="% all'anno" tipo="number" min="0" max="100" step="0.01" :valore="$quote[$c] ?? null" col="col-5 col-md-3" /></div>
            @empty<p>Ancora nessuna categoria: scrivila nella scheda dei beni.</p>@endforelse
        </x-scheda>
        <x-scheda titolo="Date"><div class="row">
            <x-campo nome="inventario_ultima_ricognizione" etichetta="Ultima ricognizione fatta altrove" tipo="date" :valore="impostazione('inventario_ultima_ricognizione')" :max="today()->format('Y-m-d')" /><x-campo nome="inventario_ultimo_rinnovo" etichetta="Ultimo rinnovo fatto altrove" tipo="date" :valore="impostazione('inventario_ultimo_rinnovo')" :max="today()->format('Y-m-d')" />
        </div></x-scheda>
        <x-scheda titolo="Regolamento del Consiglio d'istituto"><p>Il regolamento sull'inventario (art. 29, comma 3, D.I. 129/2018).</p><div class="row">
            <x-campo nome="inventario_regolamento_delibera" etichetta="Data della delibera" tipo="date" :valore="impostazione('inventario_regolamento_delibera')" :max="today()->format('Y-m-d')" /><x-campo nome="inventario_regolamento_invio" etichetta="Inviato all'Ufficio scolastico regionale il" tipo="date" :valore="impostazione('inventario_regolamento_invio')" :max="today()->format('Y-m-d')" />
        </div></x-scheda>
        <button class="btn btn-primary btn-sm">Salva</button>
    </form>
</x-layout>
