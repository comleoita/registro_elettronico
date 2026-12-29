@if ($i->provenienza === 'giua')
<li>Non si copiano: password, personale ATA e amministratori, anni scolastici passati (restano solo i crediti del triennio), circolari, avvisi e messaggi, colloqui, richieste e documenti, orario delle lezioni, osservazioni private dei docenti.</li>
<li>Restano fuori anche i voti e le annotazioni che in giua@school non sono visibili alle famiglie, perché qui si vedrebbero.</li>
@else
<li>Il personale di segreteria e i documenti allegati non si copiano.</li>
@endif
