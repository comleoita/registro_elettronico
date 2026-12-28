<x-layout :titolo="'Importa '.($tipo === 'alunni' ? 'studenti' : 'docenti')" :percorso="[($tipo === 'alunni' ? 'Studenti' : 'Docenti') => route($tipo.'.index')]">
    <x-scheda titolo="Carica il file">
        <p>CSV (separatore virgola o punto e virgola), XLSX o XLS, fino a 5000 righe. La prima riga contiene i nomi delle colonne; l'ordine è libero. Prima di salvare vedrai un'anteprima con gli errori.</p>
        <p>Modello vuoto: <a href="{{ route('importazione.modello', [$tipo, 'xlsx']) }}">Excel</a> o <a href="{{ route('importazione.modello', [$tipo, 'csv']) }}">CSV</a>.</p>
        <form method="post" action="{{ route('importazione.anteprima', $tipo) }}" enctype="multipart/form-data">@csrf
            <div class="mb-4"><label for="file">File</label><input class="form-control" type="file" id="file" name="file" accept=".csv,.txt,.xlsx,.xls" required></div>
            <button class="btn btn-primary">Mostra l'anteprima</button>
        </form>
    </x-scheda>
    <x-scheda titolo="Colonne riconosciute">
        <p>Obbligatorie: cognome, nome e codice fiscale. Sesso, data e luogo di nascita, se mancano, si ricavano dal codice fiscale. Chi ha un codice fiscale già presente viene aggiornato, gli altri vengono creati.</p>
        <p class="mb-0">{{ collect($campi)->map(fn ($c) => $c[0])->join(', ') }}.</p>
    </x-scheda>
</x-layout>
