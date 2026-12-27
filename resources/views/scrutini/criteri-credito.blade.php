<x-layout titolo="Criteri del credito scolastico" :percorso="['Scrutini' => route('scrutini.index')]">
    <p>La media decide la fascia. Nello scrutinio finale il Consiglio di classe sceglie solo fra il minimo e il massimo di quella fascia, con i criteri deliberati dal Collegio dei docenti. Riportali qui.</p>
    <div class="alert alert-info">Il massimo della fascia richiede sempre almeno 9 in comportamento: lo stabilisce la legge (art. 15, comma 2-bis, D.Lgs. 62/2017) e non si può cambiare.</div>
    <form method="post" action="{{ route('scrutini.credito') }}">@csrf @method('put')
        <x-scheda titolo="Criteri controllati dal registro">
            <p>Risultano già spuntati quando i dati lo confermano. Il Consiglio può correggerli.</p>
            @foreach (\App\Services\CriteriCredito::AUTOMATICI as $k => $n)<div class="form-check"><input type="checkbox" id="c-{{ $k }}" name="attivi[]" value="{{ $k }}" @checked(in_array($k, old('attivi', $r['attivi']), true))><label for="c-{{ $k }}">{{ $n }}</label></div>@endforeach
            <div class="row mt-4"><x-campo nome="assenze" etichetta="Frequenza assidua: assenze fino al %" tipo="number" min="0" max="25" :valore="$r['assenze']" col="col-md-5" required /></div>
        </x-scheda>
        <x-scheda titolo="Altri criteri della scuola"><div class="row"><x-area nome="altri" etichetta="Uno per riga" :valore="implode(PHP_EOL, $r['altri'])" righe="4" aiuto="Per esempio: certificazione linguistica, volontariato, attività sportiva agonistica. Li spunta il Consiglio." /></div></x-scheda>
        <x-scheda titolo="Regole"><div class="row"><x-campo nome="minimo" etichetta="Criteri necessari per il massimo" tipo="number" min="1" max="10" :valore="$r['minimo']" col="col-md-5" required /><x-spunta nome="sospesi_minimo" etichetta="Dopo la sospensione del giudizio si attribuisce sempre il minimo della fascia" :valore="$r['sospesi_minimo']" col="col-12" /></div></x-scheda>
        <button class="btn btn-primary">Salva</button>
    </form>
</x-layout>
