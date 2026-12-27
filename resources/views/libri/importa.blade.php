<x-layout titolo="Importa dal Ministero" :percorso="['Libri di testo' => route('libri.index')]">
    <x-scheda><p>Il Ministero pubblica ogni anno i libri adottati da tutte le scuole, divisi per regione. Con un solo passaggio:</p><ul><li>i docenti trovano i libri per titolo, con autori, editore, ISBN e prezzo già scritti;</li><li>gli elenchi ancora vuoti delle tue classi si compilano con i libri già adottati.</li></ul>
        <p>{{ $repertorio ? 'Libri già disponibili per la ricerca: '.number_format($repertorio, 0, ',', '.').'.' : 'Non è ancora stato importato nulla.' }} Lo scaricamento può richiedere qualche minuto: lascia aperta la pagina.</p>
        <form method="post" action="{{ route('libri.importa') }}" enctype="multipart/form-data" class="pt-3">@csrf<div class="row">
            <x-scelta nome="regione" etichetta="Regione" :opzioni="config('libri.regioni')" :valore="$regione" vuoto="Scegli" /><x-campo nome="file" etichetta="Oppure il file CSV scaricato dal portale" tipo="file" accept=".csv" />
            <x-campo nome="codici" etichetta="Codici meccanografici dei plessi" :valore="$codici" maxlength="500" aiuto="Separati da virgola. Vuoto: si aggiorna solo la ricerca dei libri." /><x-scelta nome="anno" etichetta="Anno scolastico degli elenchi" :opzioni="$anni" :valore="$anno" required /></div>
            <button class="btn btn-primary">Importa</button></form></x-scheda>
    <p class="small text-secondary">Fonte: <a href="https://dati.istruzione.it/opendata/opendata/catalogo/elements1/?area=Adozioni+libri+di+testo">Portale unico dei dati della scuola</a>, Ministero dell'Istruzione e del Merito.</p>
</x-layout>
