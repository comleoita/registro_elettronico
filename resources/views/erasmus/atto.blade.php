<x-layout :titolo="$a->nome" :percorso="['Erasmus ed eTwinning' => route('erasmus.index'), $m->titolo => route('erasmus.mobilita.show', $m)]">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('erasmus.atti.pdf', $a) }}" target="_blank">Anteprima</a></x-slot:azioni>
    <p>Rileggi e completa il testo. Le firme e l'emblema europeo si aggiungono da soli nella stampa.</p>
    <x-scheda><form method="post" action="{{ route('erasmus.atti.update', $a) }}">@csrf @method('put')<div class="row"><x-area nome="testo" etichetta="Testo" :valore="$a->testo" righe="18" data-editor="completo" required /></div>
        <button class="btn btn-outline-primary btn-sm">Salva la bozza</button> <button class="btn btn-primary btn-sm" name="emetti" value="1">Salva ed emetti</button></form></x-scheda>
</x-layout>
