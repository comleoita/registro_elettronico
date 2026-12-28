@use('App\Models\Certificato')
<x-layout titolo="Nuovo certificato" :percorso="['Certificati' => route('certificati.index')]">
    @if ($persona)<p class="lead mb-3"><strong>{{ $persona->nominativo }}</strong>@if ($cf = \App\Services\Certificati::fiscale($persona))<small class="fiscale">{{ $cf }}</small>@endif</p>@endif
    <form class="row align-items-end">@foreach ($chi as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <x-scelta nome="tipo" etichetta="Certificato" :opzioni="$tipi" :valore="$tipo" col="col-md-7" data-invia />
        @if (in_array($tipo, ['iscrizione', 'frequenza', 'esito'], true) && $iscrizioni->isNotEmpty())<x-scelta nome="iscrizione" etichetta="Anno e classe" :opzioni="$iscrizioni->mapWithKeys(fn ($i) => [$i->id => $i->classe->annoScolastico->nome.', '.$i->classe->nome])" :valore="$iscrizione?->id" col="col-md-5" data-invia />@endif
        <x-modello :tipo="'certificato_'.$tipo" :valore="request('modello_id')" col="col-md-7" data-invia />
    </form>
    @if ($gia)<div class="alert alert-warning">È già stato rilasciato un certificato sostitutivo, il n. {{ $gia->numero_completo }} del {{ $gia->emesso_il->format('d/m/Y') }}.</div>@endif
    @if ($senzaScrutinio)<div class="alert alert-info">Per questa classe non c'è uno scrutinio finale chiuso e pubblicato: voti e risultato vanno scritti a mano.</div>@endif
    @if ($chiede)<div class="alert alert-info">@if ($esame)Esame {{ $esame->anno_scolastico }}: {{ $esame->punteggio }}.@else Mancano i dati dell'esame. @endif <button type="button" class="btn btn-outline-primary btn-xs ms-2" data-modale="#modale-esame">{{ $esame ? 'Modifica' : 'Scrivi i dati dell\'esame' }}</button></div>@endif
    <form method="post" action="{{ route('certificati.store') }}">@csrf @foreach ($chi as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<input type="hidden" name="tipo" value="{{ $tipo }}"><input type="hidden" name="gettone" value="{{ $gettone }}">
        <x-scheda><div class="row pt-3">
            @unless ($persona)<x-campo nome="intestatario" etichetta="Cognome e nome" required maxlength="170" /><x-campo nome="codice_fiscale" etichetta="Codice fiscale" maxlength="16" />@endunless
            @if ($tipo === 'altro')<x-campo nome="titolo" etichetta="Titolo del certificato" col="col-12" required maxlength="150" />@endif
            <x-area nome="testo" etichetta="Testo" righe="12" :valore="$testo" required data-editor data-senza-immagini aiuto="Dove vedi … manca un dato: scrivilo o togli il punto. La dicitura di legge, il numero e la firma si aggiungono da soli." />
            @if ($tipo !== 'sostitutivo')<x-scelta nome="uso" etichetta="A chi va presentato" :opzioni="Certificato::USI" valore="privato" aiuto="Alla pubblica amministrazione basta un'autocertificazione: un certificato non si può chiedere." />@endif
            <x-scelta nome="bollo" etichetta="Imposta di bollo" :opzioni="['esente' => 'Esente', 'assolto' => 'Marca da bollo']" :valore="$studio ? 'esente' : 'assolto'" />
            <x-campo nome="bollo_note" etichetta="Motivo dell'esenzione o numero della marca" :valore="$studio ? $esenzione : null" col="col-12" required maxlength="200" />
            <x-spunta nome="firma_a_mano" etichetta="Lascia lo spazio per la firma a mano" :valore="old('firma_a_mano')" />
            @if ($persona)<x-spunta nome="visibile" :etichetta="$persona instanceof \App\Models\Alunno ? 'Fallo scaricare a studente e genitori dal registro' : 'Faglielo scaricare dal registro'" :valore="$errors->any() ? old('visibile') : true" />@endif
        </div></x-scheda>
        <button class="btn btn-primary">Emetti il certificato</button> <button class="btn btn-outline-primary ms-2" formaction="{{ route('certificati.anteprima') }}" formtarget="_blank">Anteprima</button>
    </form>
    @if ($chiede)<x-modale id="modale-esame" titolo="Dati dell'esame" :azione="route('certificati.esami.studente', $persona)" metodo="put"><input type="hidden" name="ordine" value="{{ $ordine }}">
        <x-campo nome="anno_scolastico" etichetta="Anno scolastico" :valore="$esame->anno_scolastico ?? $iscrizione?->classe->annoScolastico->nome" required placeholder="2025/2026" /><x-campo nome="voto" :etichetta="$ordine === 'secondo_grado' ? 'Voto, da 60 a 100' : 'Voto, da 6 a 10'" tipo="number" :valore="$esame?->voto" required />
        <x-campo nome="indirizzo" etichetta="Percorso di studi" :valore="$esame->indirizzo ?? $iscrizione?->classe->indirizzo" col="col-12" maxlength="160" /><x-campo nome="commissione" etichetta="Commissione" :valore="$esame?->commissione" maxlength="60" /><x-campo nome="data" etichetta="Data dell'esito" tipo="date" :valore="$esame?->data" />
        <x-campo nome="diploma" etichetta="Numero del diploma" :valore="$esame?->diploma" maxlength="60" /><x-spunta nome="lode" etichetta="Con lode" :valore="$esame?->lode" />
    </x-modale>@endif
</x-layout>
