<x-scelta nome="alunno_id" etichetta="Riguarda" :opzioni="$alunni->mapWithKeys(fn ($a) => [$a->id => $a->nominativo])" vuoto="Tutta la classe" />
<x-campo nome="data" etichetta="Data" tipo="date" :valore="today()" max="{{ today()->format('Y-m-d') }}" required />
<x-scelta nome="voce" etichetta="Chi la vede" :opzioni="['osservazione' => 'Dirigenza e docenti della classe', 'appunto' => 'Solo io (appunto personale)']" col="col-12" />
<x-area nome="testo" etichetta="Testo" righe="4" maxlength="3000" required />
<x-spunta nome="visibile_famiglia" etichetta="Mostra anche alla famiglia (solo per un'osservazione su uno studente)" col="col-12" />
