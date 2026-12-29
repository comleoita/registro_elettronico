<x-campo nome="nominativo" etichetta="Cognome e nome" maxlength="120" required /><x-campo nome="legame" etichetta="Chi è (nonna, zio, baby-sitter...)" maxlength="60" required />
<x-campo nome="documento" etichetta="Documento: tipo e numero" maxlength="80" autocomplete="off" required /><x-campo nome="telefono" etichetta="Telefono" tipo="tel" maxlength="30" />
<x-campo nome="dal" etichetta="Dal" tipo="date" :valore="today()->format('Y-m-d')" required /><x-campo nome="al" etichetta="Al" tipo="date" :valore="max(today(), anno_corrente()?->fine ?? today())->format('Y-m-d')" required />
<x-spunta nome="maggiorenne" etichetta="È una persona maggiorenne" :valore="old('maggiorenne')" col="col-12" required />
