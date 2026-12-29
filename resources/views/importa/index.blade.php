<x-layout titolo="Importa da un altro registro">
    <p>Porta nel registro un anno scolastico tenuto con un altro programma. In questo passaggio i dati si leggono soltanto: prima di cambiare qualcosa ti saranno chieste due conferme.</p>
    <nav aria-label="Da quale registro arrivi?" class="mb-4"><p class="fw-semibold mb-2">Da quale registro arrivi?</p>
        @foreach (\App\Models\ImportazioneLamp::PROVENIENZE as $codice => [$nome])
            <a class="btn {{ $codice === $da ? 'btn-primary' : 'btn-outline-primary' }} me-2 mb-2" href="{{ route('importa.index', ['da' => $codice]) }}" @if ($codice === $da) aria-current="true" @endif>{{ $nome }}</a>
        @endforeach
    </nav>
    @if ($da === 'giua')
        <p>Dall'anno in corso di giua@school arrivano sedi, classi (anche articolate), materie, cattedre, docenti, studenti, genitori, lezioni, voti, assenze, note e scrutini. Degli anni passati restano solo i crediti del triennio. La funzione è stata provata con dati inventati, non con quelli di una vera scuola.</p>
    @else
        <p>Da LAMPSchool arrivano classi, persone, lezioni, voti, presenze, note e scrutini. LAMPSchool tiene un database per ogni anno: se ne hai più di uno, ripeti l'importazione cominciando dal più vecchio.</p>
    @endif
    <div class="row"><div class="col-lg-6"><x-scheda titolo="Dal file esportato">
        <form method="post" enctype="multipart/form-data" action="{{ route('importa.file') }}">@csrf<input type="hidden" name="da" value="{{ $da }}">
            <div class="mb-4"><label for="file">File SQL esportato da MySQL (.sql o .sql.gz, massimo {{ $massimo }})</label><input class="form-control" type="file" id="file" name="file" accept=".sql,.gz,.txt" required></div>
            @if ($da === 'lampschool')<x-campo nome="prefisso" etichetta="Prefisso delle tabelle" col="col-12" maxlength="30" aiuto="Solo se il file contiene più scuole o più anni." />@endif
            <button class="btn btn-primary">Leggi il file</button></form></x-scheda></div>
    <div class="col-lg-6"><x-scheda titolo="Dal database">
        <form method="post" action="{{ route('importa.database') }}" autocomplete="off">@csrf<input type="hidden" name="da" value="{{ $da }}"><div class="row">
            <x-campo nome="host" etichetta="Server" valore="localhost" col="col-8" required /><x-campo nome="porta" etichetta="Porta" tipo="number" valore="3306" col="col-4" min="1" max="65535" required />
            <x-campo nome="database" etichetta="Nome del database" col="col-12" required /><x-campo nome="utente" etichetta="Utente" required autocomplete="off" /><x-campo nome="password" etichetta="Password" tipo="password" autocomplete="new-password" />
            @if ($da === 'lampschool')<x-campo nome="prefisso" etichetta="Prefisso delle tabelle" col="col-12" maxlength="30" aiuto="Solo se il database contiene più scuole o più anni." />@endif</div>
            <p class="small text-secondary">Le credenziali servono solo ora e non si conservano. Basta un utente che possa leggere.</p>
            <button class="btn btn-primary">Leggi il database</button></form></x-scheda></div></div>
    @if ($importazioni->isNotEmpty())<x-scheda titolo="Importazioni"><x-tabella :colonne="['Anno', 'Da', 'Origine', 'Stato', 'Chi', '']">
        @foreach ($importazioni as $x)<tr><td><a href="{{ route('importa.mostra', $x) }}">{{ $x->nome_anno }}</a></td><td>{{ $x->nomeProvenienza() }}</td><td>{{ $x->origine }}</td><td>{{ $x::STATI[$x->stato] }}<br><small class="text-secondary">{{ $x->updated_at->format('d/m/Y H:i') }}</small></td><td>{{ $x->autore?->nominativo }}</td><td>@if ($x->stato !== 'copia')<x-azione :url="route('importa.elimina', $x)" metodo="delete" classe="btn btn-link btn-xs text-danger" conferma="Togliere questa importazione dall'elenco? I dati già copiati nel registro restano.">Togli</x-azione>@endif</td></tr>@endforeach
    </x-tabella></x-scheda>@endif
</x-layout>
