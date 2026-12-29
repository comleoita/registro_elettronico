<x-campo nome="nome" etichetta="Nome" :valore="$a?->nome" maxlength="150" required col="col-12" />
<x-campo nome="categoria" etichetta="Categoria" :valore="$a?->categoria" maxlength="60" list="categorie" /><x-campo nome="unita" etichetta="Unità di misura" :valore="$a?->unita ?? 'pezzi'" maxlength="30" required aiuto="Per esempio pezzi, risme, confezioni." />
<x-campo nome="scorta_minima" etichetta="Scorta minima" tipo="number" min="0" step="1" :valore="$a?->scorta_minima ?? 0" aiuto="Sotto questo numero arriva un avviso. 0: nessun avviso." /><x-campo nome="posto" etichetta="Dove si trova" :valore="$a?->posto" maxlength="100" />
<x-campo nome="codice_barre" etichetta="Codice a barre" :valore="$a?->codice_barre" maxlength="64" autocomplete="off" />
<datalist id="categorie">@foreach ($categorie as $c)<option value="{{ $c }}"></option>@endforeach</datalist>
