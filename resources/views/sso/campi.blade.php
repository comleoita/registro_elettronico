<div class="row">
    <x-campo nome="nome" etichetta="Nome del servizio" required maxlength="100" col="col-12" />
    @if ($nuova)<x-scelta nome="tipo" etichetta="Tipo" :opzioni="['sito' => 'Sito o giornalino (per esempio WordPress)', 'google' => 'Google Workspace']" col="col-12" />@endif
    <x-area nome="ritorni" etichetta="Indirizzi di ritorno, uno per riga" col="col-12" righe="3" aiuto="Li fornisce il servizio da collegare. Puoi aggiungerli anche dopo, prima di attivarlo." />
</div>
<fieldset><legend class="h6">Chi può entrare</legend><div class="row">@foreach ($ruoli as $k => $n)<x-spunta nome="ruoli[]" :val="$k" :etichetta="$n" :valore="in_array($k, old('ruoli', $nuova ? ['dirigente', 'vicedirigente', 'docente', 'segreteria', 'studente'] : []), true)" col="col-md-6" />@endforeach</div></fieldset>
<hr><div class="row"><x-spunta nome="attiva" etichetta="Servizio attivo" :valore="(bool) old('attiva')" col="col-12" /></div>
