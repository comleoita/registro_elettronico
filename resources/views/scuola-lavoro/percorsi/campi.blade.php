{{-- $p: percorso da modificare, o null --}}
<x-campo nome="titolo" etichetta="Titolo del percorso" maxlength="160" :valore="$p?->titolo" col="col-12" required />
<x-scelta nome="tutor_id" etichetta="Tutor interno (docente)" :opzioni="$docenti" :valore="$p?->tutor_id" vuoto="Scegli" required /><x-campo nome="tutor_esterno" etichetta="Tutor esterno (struttura)" maxlength="120" :valore="$p?->tutor_esterno" required /><x-modello tipo="patto_fsl" etichetta="Modello del patto" :valore="$p?->modello_id" />
<x-campo nome="dal" etichetta="Dal" tipo="date" :valore="$p?->dal" col="col-6 col-md-4" required /><x-campo nome="al" etichetta="Al" tipo="date" :valore="$p?->al" col="col-6 col-md-4" required /><x-campo nome="ore_previste" etichetta="Ore previste" tipo="number" min="1" max="600" :valore="$p?->ore_previste" col="col-md-4" required />
<x-campo nome="orario" etichetta="Giorni e orario" maxlength="200" :valore="$p?->orario" col="col-12" aiuto="Per esempio: dal lunedì al venerdì, 9:00-13:00." />
<x-area nome="attivita" etichetta="Attività e obiettivi" :valore="$p?->attivita" righe="4" maxlength="3000" aiuto="Che cosa farà e che cosa imparerà: va nel patto formativo." />
