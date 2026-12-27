<x-campo nome="titolo" etichetta="Titolo" maxlength="300" col="col-md-8" required /><x-campo nome="volume" etichetta="Volume" maxlength="20" col="col-md-4" />
<x-campo nome="isbn" etichetta="ISBN" maxlength="20" inputmode="numeric" aiuto="Vuoto solo per dispense e materiali della scuola." /><x-campo nome="prezzo" etichetta="Prezzo di copertina, in euro" tipo="number" step="0.01" min="0" />
<x-campo nome="autori" etichetta="Autori" maxlength="300" /><x-campo nome="editore" etichetta="Editore" maxlength="150" />
<x-campo nome="sottotitolo" etichetta="Sottotitolo" maxlength="300" /><x-scelta nome="versione" etichetta="Versione" :opzioni="\App\Models\Libro::VERSIONI" vuoto="Non indicata" />
