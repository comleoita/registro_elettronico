<x-campo nome="titolo" etichetta="Attività" maxlength="160" col="col-12" required />
<x-scelta nome="tipo" etichetta="Tipo" :opzioni="\App\Models\FormazioneLavoro::TIPI" valore="interna" required /><x-campo nome="ente" etichetta="Ente o struttura" maxlength="160" aiuto="Se diverso dalla scuola." />
<x-campo nome="dal" etichetta="Dal" tipo="date" col="col-6 col-md-4" required /><x-campo nome="al" etichetta="Al" tipo="date" col="col-6 col-md-4" required /><x-campo nome="ore" etichetta="Ore" tipo="number" min="0.25" max="500" step="0.25" col="col-md-4" required />
<x-campo nome="note" etichetta="Note" maxlength="200" col="col-12" />
