<x-campo nome="nome" etichetta="Nome dell'app" required maxlength="100" col="col-12" aiuto="Compare quando la persona collega il telefono." />
<x-area nome="ritorni" etichetta="Indirizzi di ritorno, uno per riga" col="col-12" righe="3" aiuto="Li indica chi sviluppa l'app, per esempio it.edu.scuola.app:/ritorno." required />
<fieldset class="col-12"><legend class="h6">Chi può usarla</legend><div class="row">@foreach ($ruoli as $k => $n)<x-spunta nome="ruoli[]" :val="$k" :etichetta="$n" :valore="in_array($k, old('ruoli', $nuova ? $ruoli->keys()->all() : []), true)" col="col-md-6" />@endforeach</div></fieldset>
<x-spunta nome="attiva" etichetta="App attiva" :valore="(bool) old('attiva', $nuova)" col="col-12 mt-3" />
