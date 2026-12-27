@if (count($caselle) > 1)<x-scelta nome="casella" etichetta="Da" :opzioni="$caselle" :valore="$da ?? 'peo'" col="col-md-4" required />@else<input type="hidden" name="casella" value="{{ array_key_first($caselle) }}">@endif
<x-campo nome="a" etichetta="A" :valore="$a ?? null" :col="count($caselle) > 1 ? 'col-md-8' : 'col-12'" maxlength="4000" required :list="isset($rubrica) ? 'indirizzi' : null" autocomplete="off" aiuto="Più indirizzi si separano con una virgola. Ognuno riceve il suo messaggio e non vede gli altri." />
<x-campo nome="oggetto" etichetta="Oggetto" :valore="$oggetto ?? null" maxlength="250" col="col-12" required />
<x-area nome="testo" etichetta="Messaggio" righe="10" required data-editor data-senza-immagini />
<x-campo nome="allegati[]" etichetta="Allegati (facoltativi)" tipo="file" multiple aiuto="Massimo 20 MB in tutto." /><x-scelta nome="voce_id" etichetta="Titolario" :opzioni="$voci" :valore="$voce ?? null" vuoto="Da classificare" />
<x-spunta nome="riservata" etichetta="Riservato: lo vedono solo dirigenza, chi lo registra e gli assegnatari" :valore="old('riservata', $riservata ?? false)" col="col-12 mb-3" />
