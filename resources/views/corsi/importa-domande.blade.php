{{-- Domande da un file JSON, per il quiz o per l'archivio. --}}
<x-modale id="modale-importa" titolo="Importa domande" :azione="$azione" salva="Importa" larga file>
    <div class="col-12"><p>Il file di esempio ha una domanda per ogni tipo e le istruzioni. Puoi compilarlo a mano, oppure darlo a uno strumento di intelligenza artificiale e chiedere domande con la stessa struttura.</p>
        <p><a class="btn btn-outline-primary btn-xs" href="{{ route('corsi.domande.esempio') }}">Scarica il file di esempio</a></p></div>
    <div class="col-12 mb-4"><label for="file-domande">File JSON</label><input class="form-control" type="file" id="file-domande" name="file" accept=".json,.txt,application/json"></div>
    <x-area nome="json" etichetta="Oppure incolla qui il testo" righe="6" class="testo-codice" spellcheck="false" />
    @if ($materie !== null)<x-scelta nome="materia_id" etichetta="Materia" :opzioni="$materie" vuoto="Nessuna" /><x-spunta nome="condivisa" etichetta="Condividi con i colleghi della materia" />
    @elseif (auth()->user()->conduceCorsi())<x-spunta nome="in_archivio" etichetta="Salva anche nel mio archivio, per riusarle" col="col-12" />@endif
</x-modale>
