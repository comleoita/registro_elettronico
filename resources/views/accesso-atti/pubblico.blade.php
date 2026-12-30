<x-sito.pagina titolo="Registro degli accessi" :percorso="['Amministrazione trasparente' => route('sito.trasparenza')]">
    <x-sito.testata titolo="Registro degli accessi" testo="Le richieste di accesso ricevute dalla scuola e il loro esito, senza dati personali." />
    <div class="container py-4">
        <x-tabella :colonne="['Numero', 'Data richiesta', 'Tipo', 'Oggetto', 'Controinteressati', 'Data decisione', 'Esito', 'Riesame']" vuoto="Nessuna richiesta pubblicata.">
            @foreach ($righe as $riga)<tr>@foreach ($riga as $v)<td>{{ $v }}</td>@endforeach</tr>@endforeach
        </x-tabella>
    </div>
</x-sito.pagina>
