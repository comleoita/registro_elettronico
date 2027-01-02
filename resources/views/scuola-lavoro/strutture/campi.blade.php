<x-campo nome="nome" etichetta="Nome" maxlength="160" :valore="$s?->nome" col="col-12" required />
<x-scelta nome="tipo" etichetta="Tipo" :opzioni="\App\Models\Fsl\Struttura::TIPI" :valore="$s?->tipo ?? 'impresa'" required /><x-campo nome="codice_fiscale" etichetta="Codice fiscale o partita IVA" maxlength="16" :valore="$s?->codice_fiscale" />
<x-campo nome="sede" etichetta="Sede" maxlength="200" :valore="$s?->sede" /><x-campo nome="settore" etichetta="Settore" maxlength="120" :valore="$s?->settore" aiuto="Per esempio: informatica, musei, sanità." />
<x-campo nome="rappresentante" etichetta="Legale rappresentante" maxlength="120" :valore="$s?->rappresentante" aiuto="Firma la convenzione." /><x-campo nome="rappresentante_cf" etichetta="Codice fiscale del legale rappresentante" maxlength="16" :valore="$s?->rappresentante_cf" aiuto="Serve solo per la firma online." />
<x-campo nome="referente" etichetta="Referente per la scuola" maxlength="120" :valore="$s?->referente" />
<x-campo nome="email" etichetta="Email" tipo="email" maxlength="160" :valore="$s?->email" /><x-campo nome="telefono" etichetta="Telefono" tipo="tel" maxlength="40" :valore="$s?->telefono" />
<x-campo nome="posti" etichetta="Studenti accolti insieme" tipo="number" min="0" max="500" :valore="$s?->posti" /><x-scelta nome="rischio" etichetta="Rischio (dal documento di valutazione)" :opzioni="array_map(fn ($r) => $r[0], \App\Models\Fsl\Struttura::RISCHI)" :valore="$s?->rischio" vuoto="Non indicato" />
<x-campo nome="note" etichetta="Note" maxlength="500" :valore="$s?->note" col="col-12" />
