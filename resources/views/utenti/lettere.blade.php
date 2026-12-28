<x-layout titolo="Lettere con le credenziali" :percorso="['Utenze e credenziali' => route('utenti.index')]">
    <p class="lead">Nome utente e password provvisoria per molte persone insieme, da stampare o da mandare per email.</p>
    <x-senza-codice />
    <form class="row">
        <x-scelta nome="chi" etichetta="Per chi" :opzioni="\App\Services\LettereCredenziali::CHI" :valore="$chi" col="col-md-4" data-invia />
        <x-scelta nome="quali" etichetta="Quali" :opzioni="\App\Services\LettereCredenziali::QUALI" :valore="$quali" col="col-md-8" data-invia />
        <x-modello tipo="lettera_credenziali" etichetta="Modello della lettera" :valore="$modello" col="col-md-4" data-invia />
        <x-scelta nome="classi[]" etichetta="Classi" :opzioni="$tutte" :valore="$classi" col="col-md-8" multiple aiuto="Se non ne scegli nessuna valgono tutte." />
        <div class="col-md-4 mb-5"><button class="btn btn-outline-primary btn-sm">Aggiorna</button></div>
    </form>
    @if ($quali !== 'mancanti')<div class="alert alert-warning">{{ $quali === 'tutti' ? 'Anche chi usa già il registro dovrà rientrare con la password nuova: la sua smette di funzionare.' : 'Le lettere già consegnate a queste persone non valgono più: funziona solo la password dell\'ultima.' }}</div>@endif
    @if ($google !== null && $chi === 'studenti' && $totale)
        <div class="alert alert-warning">A Google si entra con la password del registro: quella nuova vale anche lì.
            {{ $google === $totale ? 'Ogni lettera riporta anche l\'account Google.' : "L'account Google compare in $google su $totale: gli altri non ne hanno ancora uno abbinato." }}
            @if ($google < $totale)@can('dirigente')<a href="{{ route('utenti.index', ['ruolo' => 'studente']) }}">Abbina gli account</a>@else Li abbina il dirigente.@endcan @endif</div>
    @endif
    @php($dati = collect(['chi' => $chi, 'quali' => $quali] + ($modello ? ['modello_id' => $modello] : []))->merge(collect($classi)->mapWithKeys(fn ($c, $i) => ["classi[$i]" => $c]))->all())
    <x-scheda titolo="{{ $totale === 1 ? '1 persona' : $totale.' persone' }}">
        <p>{{ $conEmail }} con un indirizzo email, {{ $senzaEmail }} senza.@if ($chi === 'studenti') Le lettere dei minorenni si mandano ai genitori, quelle dei maggiorenni a loro.@endif</p>
        @if ($totale)
            <div class="d-flex flex-wrap gap-2">
                @if ($conEmail && $posta)<x-azione :url="route('utenti.lettere.invia')" :dati="$dati" classe="btn btn-primary btn-sm" :conferma="($google ? 'Le password nuove valgono anche per Google. ' : '').'Mandare '.($conEmail === 1 ? 'una lettera' : $conEmail.' lettere').' per email? Controlla prima che gli indirizzi in elenco siano giusti: chi riceve il messaggio può entrare nel registro.'">Invia per email ({{ $conEmail }})</x-azione>@endif
                @if ($totale <= $massimo)<x-azione :url="route('utenti.lettere.stampa')" :dati="$dati" :conferma="$quali === 'mancanti' && ! $google ? null : 'Creare '.($totale === 1 ? 'una password nuova' : $totale.' password nuove').'? Quelle di adesso smettono di funzionare'.($google ? ', anche per Google.' : '.')" classe="btn btn-outline-primary btn-sm">Stampa tutte ({{ $totale }})</x-azione>@endif
                @if ($senzaEmail && $conEmail && $senzaEmail <= $massimo)<x-azione :url="route('utenti.lettere.stampa')" :dati="$dati + ['senza_email' => 1]" classe="btn btn-outline-primary btn-sm">Stampa solo chi non ha l'email ({{ $senzaEmail }})</x-azione>@endif
            </div>
            <p class="small text-secondary mt-3">Ogni lettera contiene una password nuova. Se perdi il PDF, scegli "Chi non è mai entrato" e ristampa.@if ($totale > $massimo) Si stampano al massimo {{ $massimo }} lettere alla volta: scegli alcune classi.@endif</p>
            @unless ($posta)<div class="alert alert-info mb-0">Per l'invio serve la posta in uscita.@can('dirigenza') <a href="{{ route('impostazioni.posta') }}">Configura la posta elettronica</a>@else La configura la dirigenza.@endcan</div>@endunless
            <x-tabella :colonne="['Nominativo', 'Classe', 'Nome utente', 'Email', 'Ultima lettera']">
                @foreach ($elenco as $r)<tr><td>{{ $r->persona->nominativo }}</td><td>{{ $r->classe }}</td><td>{{ $r->persona->user?->username ?? 'da creare' }}</td><td>{{ implode(', ', $r->indirizzi) ?: 'manca' }}</td><td>@if ($r->consegna){{ \App\Models\ConsegnaCredenziali::STATI[$r->consegna->stato] }} il {{ $r->consegna->updated_at->format('d/m/Y') }}@else mai @endif</td></tr>@endforeach
            </x-tabella>
            {{ $elenco->links('pagine') }}
        @else
            <p class="mb-0">Nessuna lettera da preparare con questa scelta.</p>
        @endif
    </x-scheda>
    @if ($stati->isNotEmpty())
        <x-scheda titolo="Invii per email">
            <div class="numeri">@foreach (['in_coda' => 'In partenza', 'inviata' => 'Inviate', 'errore' => 'Non inviate'] as $k => $n)<div><strong>{{ $stati[$k] ?? 0 }}</strong>{{ $n }}</div>@endforeach</div>
            @if ($stati['in_coda'] ?? 0)<x-azione :url="route('utenti.lettere.ferma')" conferma="Fermare le email non ancora partite?" classe="btn btn-outline-danger btn-sm">Ferma gli invii</x-azione>@endif
            @if ($errori->isNotEmpty())<x-tabella :colonne="['Nominativo', 'Problema']">@foreach ($errori as $c)<tr><td>{{ $c->user->nominativo }}</td><td>{{ $c->errore }}</td></tr>@endforeach</x-tabella>@endif
        </x-scheda>
    @endif
    @can('dirigente')<p class="small">Il testo si cambia da <a href="{{ route('modelli.edit', \App\Models\Modello::scelto('lettera_credenziali', $modello)) }}">Modelli dei documenti</a>.</p>@endcan
</x-layout>
