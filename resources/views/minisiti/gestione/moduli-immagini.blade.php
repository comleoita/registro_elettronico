<x-modale id="carica-immagini" titolo="Carica immagini" :azione="$carica" salva="Carica" file>
    <x-campo nome="immagini[]" etichetta="Immagini" tipo="file" col="col-12" accept="image/jpeg,image/png,image/gif,image/webp" multiple required aiuto="Fino a 30 insieme, massimo 20 MB ciascuna. Vengono ridotte e perdono i dati nascosti, come il luogo dello scatto." />
    <x-campo nome="etichetta" etichetta="Nome" col="col-12" maxlength="200" aiuto="Se ne carichi più di una, ognuna riceve anche un numero. Vuoto: si usa il nome del file." />
    <x-campo nome="descrizione" etichetta="Testo alternativo" col="col-12" maxlength="250" aiuto="Che cosa mostra: lo legge chi non può vedere l'immagine." />
    <x-campo nome="parole" etichetta="Parole chiave" col="col-12" maxlength="250" aiuto="Separate da virgola, per esempio: laboratorio, robotica, open day." />
    <p class="col-12 small mb-0">Se si riconoscono studenti serve il consenso.</p>
</x-modale>
<x-modale id="modifica-immagine" titolo="Modifica immagine" azione="#" metodo="put">
    <x-campo nome="etichetta" etichetta="Nome" col="col-12" maxlength="200" /><x-campo nome="descrizione" etichetta="Testo alternativo" col="col-12" maxlength="250" aiuto="Che cosa mostra: lo legge chi non può vedere l'immagine." /><x-campo nome="parole" etichetta="Parole chiave" col="col-12" maxlength="250" aiuto="Separate da virgola." />
</x-modale>
