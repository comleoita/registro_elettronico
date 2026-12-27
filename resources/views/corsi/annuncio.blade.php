<x-corso :corso="$corso" titolo="Modifica annuncio">
    <x-scheda><form method="post" action="{{ route('corsi.annunci.aggiorna', $annuncio) }}" enctype="multipart/form-data">@csrf @method('put')<div class="row">
        <x-area nome="testo" etichetta="Testo" righe="8" :valore="$annuncio->testo" data-editor="breve" />
        <div class="col-12 mb-4"><label for="file-annuncio">Aggiungi file</label><input class="form-control" type="file" id="file-annuncio" name="allegati[]" multiple></div>
        <x-spunta nome="commenti" etichetta="Si può commentare" :valore="$annuncio->commenti" /><x-spunta nome="in_alto" etichetta="Tieni in alto" :valore="$annuncio->in_alto" />
    </div><button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>
</x-corso>
