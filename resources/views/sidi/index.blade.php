@use('App\Models\Sidi\Invio')
@use('App\Services\Sidi\Flusso')
<x-layout titolo="Scambio con il SIDI">
    <p>Il registro prepara i file e legge gli elenchi del Ministero. Sul portale li carichi e li scarichi tu: non parte niente da solo.</p>
    <div class="row">
        <div class="col-lg-6 mb-4"><section class="scheda h-100"><h2 class="h5">1. Prendi i codici degli studenti</h2>
            <p>Hanno il codice SIDI <strong>{{ $collegati }} studenti su {{ $totale }}</strong>.</p>
            <p>Scarica l'elenco dal portale e caricalo qui: il registro lo confronta con le sue schede e ti mostra le differenze.</p>
            <a class="btn btn-primary btn-sm" href="{{ route('sidi.elenco.form') }}">Carica un elenco</a></section></div>
        <div class="col-lg-6 mb-4"><section class="scheda h-100"><h2 class="h5">2. Scrivi i codici della scuola</h2>
            <p>{{ $mancano ? ($mancano === 1 ? 'Manca un codice.' : "Mancano $mancano codici.") : 'I codici ci sono tutti.' }}</p>
            <p>Sedi, indirizzi, piani di studi, materie e Stati hanno sul portale un codice che si copia una volta sola.</p>
            <a class="btn btn-outline-primary btn-sm" href="{{ route('sidi.codici') }}">Apri i codici</a></section></div>
    </div>
    <x-scheda titolo="3. Comunica i dati">
        <div class="row">
            <div class="col-lg-6"><h3 class="h6">Con un file da caricare</h3>
                <p class="small text-secondary">Seguono i tracciati pubblicati dal Ministero. Il portale accetta i file solo da un fornitore riconosciuto: senza il suo codice usa i prospetti.</p>
                <ul class="da-fare">@foreach ($flussi as $k => $f)<li><a href="{{ route('sidi.file.mostra', $k) }}">{{ $f::nome() }}</a><br><small>{{ $f::descrizione() }}</small></li>@endforeach</ul></div>
            <div class="col-lg-6"><h3 class="h6">Scrivendoli sul portale</h3>
                <p class="small text-secondary">Prospetti da tenere accanto mentre compili, in Excel, CSV o PDF. Funzionano subito.</p>
                <ul class="da-fare">@foreach ($prospetti as $k => $p)<li><a href="{{ route('sidi.prospetti.index', ['quale' => $k]) }}">{{ $p[0] }}</a><br><small>{{ $p[1] }}</small></li>@endforeach</ul></div>
        </div>
    </x-scheda>
    <x-scheda titolo="File preparati" id="invii">
        <p class="small text-secondary">Dopo il caricamento controlla l'esito sul portale e segnalo qui. Il registro conserva solo il nome e l'impronta del file, non i dati.</p>
        <x-tabella :colonne="['Quando', 'File', 'Studenti', 'Esito', '']" vuoto="Non hai ancora preparato nessun file.">
            @foreach ($invii as $i)<tr><td class="text-nowrap">{{ $i->created_at->format('d/m/Y H:i') }}<br><small>{{ $i->autore?->name }}</small></td>
                <td>{{ Flusso::TUTTI[$i->flusso]::nome() }}<br><small class="text-break">{{ $i->file }}</small></td>
                <td>{{ $i->alunni }}@if ($i->esclusi)<br><small>{{ $i->esclusi }} esclusi</small>@endif</td>
                <td><span @class(['badge', 'bg-success' => $i->stato === 'accettato', 'bg-danger' => $i->stato === 'respinto', 'bg-warning' => $i->stato === 'errori', 'bg-secondary' => in_array($i->stato, ['preparato', 'caricato'])])>{{ Invio::STATI[$i->stato] }}</span>@if ($i->nota)<br><small>{{ $i->nota }}</small>@endif</td>
                <td><button type="button" class="btn btn-link btn-xs" data-modale="#modale-esito" data-dati="{{ json_encode(['azione' => route('sidi.invii.esito', $i), 'campi' => ['stato' => $i->stato, 'nota' => $i->nota]]) }}">Segna l'esito</button>
                    @if ($i->stato === 'preparato')<x-azione :url="route('sidi.invii.elimina', $i)" metodo="delete" conferma="Eliminare questa riga? Il file che hai scaricato resta sul tuo computer." classe="btn btn-link btn-xs">Elimina</x-azione>@endif</td></tr>@endforeach
        </x-tabella>
    </x-scheda>
    <x-scheda titolo="Come si fa sul portale" id="istruzioni">
        <h3 class="h6">La prima volta</h3>
        <ol><li>Entra nel SIDI con l'utenza della scuola e apri <strong>Alunni &gt; Gestione alunni &gt; Utilità &gt; Scelta operativa</strong>.</li>
            <li>Scegli la trasmissione dai pacchetti locali certificati e indica il fornitore.</li>
            <li>Chiedi il <strong>codice di prenotazione</strong> e scrivilo nella pagina dei codici.</li>
            <li>Controlla che sedi, indirizzi, classi e piani di studi siano già sul portale: devono esserci prima del file.</li></ol>
        <h3 class="h6">Per avere l'elenco degli studenti</h3>
        <p>Apri <strong>Anagrafe nazionale &gt; Esportazione dati</strong> e scarica il file Excel. Vanno bene anche gli archivi ZIP delle iscrizioni online.</p>
        <h3 class="h6">Per caricare un file</h3>
        <ol><li>Apri <strong>Trasmissione flussi</strong> e scegli il file ZIP così com'è, senza rinominarlo o aprirlo.</li>
            <li>Di solito dopo un giorno trovi il risultato in <strong>Esito trasmissione</strong>. Leggi gli scarti, correggi nel registro e prepara un file nuovo.</li>
            <li>Quando è tutto giusto conferma la trasmissione sul portale.</li></ol>
        <p class="small text-secondary mb-0">I nomi delle voci possono cambiare: valgono quelli delle guide sul portale.</p>
    </x-scheda>
    <x-modale id="modale-esito" titolo="Esito sul portale" azione="" metodo="put"><x-scelta nome="stato" etichetta="Esito" :opzioni="Invio::STATI" col="col-12" required /><x-campo nome="nota" etichetta="Note, per esempio gli scarti" maxlength="500" col="col-12" /></x-modale>
</x-layout>
