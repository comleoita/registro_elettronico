<x-layout titolo="Carica un elenco del SIDI" :percorso="['Scambio con il SIDI' => route('sidi.index')]">
    @if ($aperto)<div class="alert alert-info">C'è già un elenco aperto. <a href="{{ route('sidi.elenco.confronto') }}">Riprendi il confronto</a> oppure caricane un altro.</div>@endif
    <x-scheda titolo="File scaricato dal portale">
        <p>Excel, CSV o ZIP. Prima di cambiare qualcosa vedi tutte le differenze e scegli tu.</p>
        <form method="post" action="{{ route('sidi.elenco.carica') }}" enctype="multipart/form-data">@csrf<div class="row">
            <x-campo nome="file" etichetta="Elenco" tipo="file" accept=".csv,.txt,.xls,.xlsx,.zip" col="col-12" required />
            <x-spunta nome="solo_iscrizioni" etichetta="È un elenco parziale, per esempio le nuove iscrizioni" col="col-12 mb-4" aiuto="Non ti segnala gli studenti del registro che nel file non ci sono." />
        </div><button class="btn btn-primary">Continua</button></form>
    </x-scheda>
</x-layout>
