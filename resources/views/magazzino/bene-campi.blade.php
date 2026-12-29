@use('App\Models\Magazzino\Bene')
<x-campo nome="nome" etichetta="Nome" :valore="$b?->nome" maxlength="150" required col="col-12" />
<x-campo nome="categoria" etichetta="Categoria" :valore="$b?->categoria" maxlength="60" list="categorie-beni" /><x-campo nome="seriale" etichetta="Matricola" :valore="$b?->seriale" maxlength="100" autocomplete="off" />
<x-scelta nome="aula_id" etichetta="Aula o laboratorio" :opzioni="$aule" :valore="$b?->aula_id" vuoto="Nessuna" /><x-campo nome="posto" etichetta="Posto" :valore="$b?->posto" maxlength="100" aiuto="Per esempio armadio 2." />
<x-scelta nome="stato" etichetta="Stato" :opzioni="Bene::STATI" :valore="$b?->stato ?? 'buono'" required /><x-campo nome="valore" etichetta="Valore con IVA (€)" tipo="number" min="0" step="0.01" :valore="$b?->valore" aiuto="Oltre 200 euro il bene va nell'inventario ufficiale della scuola, che qui non si tiene." />
<x-campo nome="acquistato_il" etichetta="Acquistato il" tipo="date" :valore="$b?->acquistato_il" :max="today()->format('Y-m-d')" /><x-campo nome="fornitore" etichetta="Fornitore" :valore="$b?->fornitore" maxlength="150" />
<x-area nome="note" etichetta="Note" :valore="$b?->note" righe="2" maxlength="500" />
<datalist id="categorie-beni">@foreach ($categorie as $c)<option value="{{ $c }}"></option>@endforeach</datalist>
