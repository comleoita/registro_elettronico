@php
    $i = $iniziali;
    $registro = (bool) $attesa?->origine_type;
    $versoIniziale = old('verso', $i['verso'] ?? 'entrata');
    $rari = ['soggetto', 'mezzo', 'mittente_protocollo', 'mittente_data', 'arrivata_il', 'differimento', 'tipo_documento', 'altri', 'conoscenza', 'collocazione', 'conservazione', 'rispondere_entro', 'riservata_fino', 'emergenza_id', 'emergenza_numero', 'emergenza_il', 'salva_modello', 'recapito', 'gara', 'gara_scade'];
@endphp
<x-layout titolo="Protocolla" :percorso="['Protocollo' => route('protocollo.index')]">
    @if ($modelli->isNotEmpty() && ! $attesa && ! $risposta)<x-slot:azioni><form class="d-flex gap-2 align-items-center"><label for="modello" class="visually-hidden">Modello</label><select class="form-select form-select-sm" name="modello" id="modello">@foreach ($modelli as $k => $n)<option value="{{ $k }}" @selected(request('modello') == $k)>{{ $n }}</option>@endforeach</select><button class="btn btn-outline-primary btn-sm">Usa il modello</button></form></x-slot:azioni> @endif
    <form method="post" action="{{ route('protocollo.store') }}" enctype="multipart/form-data">@csrf
        @if ($attesa)<input type="hidden" name="attesa" value="{{ $attesa->id }}">@endif @if ($risposta)<input type="hidden" name="risposta" value="{{ $risposta->id }}">@endif
        <x-scheda>
            @if ($registro)<input type="hidden" name="verso" value="{{ $attesa->verso }}"><p>{{ $attesa->nome_tipo }}, {{ mb_strtolower(config('protocollo.versi')[$attesa->verso]) }}. File, corrispondenti e fascicolo arrivano dal registro.</p>
            @else<fieldset class="scelta-verso"><legend class="visually-hidden">Tipo di protocollo</legend>@foreach (['entrata' => 'Ricevuto', 'uscita' => 'Spedito', 'interno' => 'Interno'] as $k => $n)<input type="radio" class="btn-check" name="verso" id="verso-{{ $k }}" value="{{ $k }}" @checked($versoIniziale === $k)><label class="btn btn-outline-primary" for="verso-{{ $k }}">{{ $n }}</label>@endforeach</fieldset>@endif
            <div class="row mt-4">
                @unless ($registro)<x-campo nome="corrispondente" etichetta="Mittente o destinatario" :valore="$i['corrispondente'] ?? null" maxlength="200" list="rubrica" autocomplete="off" col="col-12" aiuto="Chi lo manda, oppure a chi va. Per un documento interno può restare vuoto." />
                <datalist id="rubrica">@foreach ($rubrica as $n)<option value="{{ $n }}">@endforeach</datalist>@endunless
                <x-area nome="oggetto" etichetta="Oggetto" :valore="$i['oggetto'] ?? null" righe="2" maxlength="1000" required />
                <x-campo nome="documenti[]" :etichetta="$attesa ? 'Aggiungi altri file' : 'Documento e allegati'" tipo="file" multiple aiuto="Il primo file è il documento principale. Massimo 20 MB ciascuno." />
                <x-scelta nome="voce_id" etichetta="Titolario" :opzioni="$voci" :valore="$i['voce_id'] ?? null" vuoto="Da classificare" />
                @if ($dati['documenti'] ?? [])<div class="col-12 mb-3"><strong>File già caricati</strong><ul class="da-fare">@foreach ($dati['documenti'] as $n => $f)<li>@if ($f['mime'] === 'message/rfc822')@include('protocollo.file-eml', ['nome' => $f['nome'], 'visualizza' => route('protocollo.attese.visualizza', [$attesa, $n]), 'scarica' => route('protocollo.attese.file', [$attesa, $n])])@else<a href="{{ route('protocollo.attese.file', [$attesa, $n]) }}">{{ $f['nome'] }}</a>@endif</li>@endforeach</ul></div>@endif
                @if ($dati['testo'] ?? null)<div class="col-12 mb-3"><details open><summary>Testo del messaggio</summary><p class="testo-libero mt-2">{{ $dati['testo'] }}</p></details></div>@endif
                @include('protocollo.scelta-fascicoli')
                <x-spunta nome="riservata" etichetta="Riservato: lo vedono solo dirigenza, chi lo registra e gli assegnatari" :valore="old('riservata', $i['riservata'] ?? false)" col="col-12 mb-3" />
            </div>
            <details @if ($errors->hasAny(['persone', 'uffici', 'nota'])) open @endif><summary>Assegna a qualcuno</summary><div class="row pt-4">
                <x-scelta nome="persone[]" etichetta="Persone" :opzioni="$persone" multiple aiuto="Con Ctrl ne scegli più di una." /><x-scelta nome="uffici[]" etichetta="Uffici" :opzioni="array_combine($uffici, $uffici)" multiple /><x-campo nome="nota" etichetta="Nota per chi lo riceve" maxlength="500" col="col-md-8" /><x-campo nome="rispondere_entro" etichetta="Rispondere entro" tipo="date" col="col-md-4" /></div></details>
            <details class="mt-3" @if ($errors->hasAny($rari)) open @endif><summary>Altri dati</summary><div class="row pt-4">
                <x-scelta nome="mezzo" etichetta="Come è arrivato o partito" :opzioni="config('protocollo.mezzi')" :valore="$i['mezzo'] ?? null" vuoto="Non indicato" col="col-md-4" /><x-campo nome="tipo_documento" etichetta="Tipo di documento" :valore="$i['tipo_documento'] ?? null" maxlength="100" col="col-md-4" /><x-campo nome="arrivata_il" etichetta="Arrivato il" tipo="date" :valore="$i['arrivata_il'] ?? null" col="col-md-4" />
                <x-campo nome="mittente_protocollo" etichetta="Protocollo del mittente" maxlength="100" col="col-md-4" /><x-campo nome="mittente_data" etichetta="Data del mittente" tipo="date" col="col-md-4" /><x-scelta nome="conservazione" etichetta="Da conservare" :opzioni="config('protocollo.conservazione')" :valore="$i['conservazione'] ?? null" vuoto="Secondo il titolario" col="col-md-4" />
                @unless ($registro)<x-scelta nome="soggetto" etichetta="Chi è" :opzioni="config('protocollo.soggetti')" :valore="$i['soggetto'] ?? null" vuoto="Come in rubrica" col="col-12" /><x-area nome="altri" etichetta="Altri mittenti o destinatari, uno per riga" col="col-md-6" /><x-area nome="conoscenza" etichetta="Per conoscenza, uno per riga" col="col-md-6" /><x-campo nome="recapito" etichetta="Email, PEC o indirizzo" :valore="$i['recapito'] ?? null" maxlength="300" />
                @if ($gruppi)<x-scelta nome="gruppi[]" etichetta="Gruppi della rubrica" :opzioni="$gruppi" multiple />@endif @endunless
                <x-campo nome="collocazione" etichetta="Dove si trova la carta" maxlength="200" /><x-campo nome="riservata_fino" etichetta="Riservato fino al" tipo="date" /><x-campo nome="differimento" etichetta="Motivo del ritardo" maxlength="500" aiuto="Serve se si registra oltre {{ impostazione('protocollo_giorni', '3') }} giorni lavorativi dall'arrivo." />
                @unless ($registro)<x-campo nome="gara" etichetta="Offerta in busta chiusa per la gara" maxlength="200" col="col-md-8" aiuto="I file non si potranno aprire, nemmeno dalla dirigenza, fino all'apertura delle buste." /><x-campo nome="gara_scade" etichetta="Termine delle offerte" tipo="datetime-local" col="col-md-4" />@endunless
                @if ($emergenze->isNotEmpty())<x-scelta nome="emergenza_id" etichetta="Dal registro di emergenza" :opzioni="$emergenze->mapWithKeys(fn ($e) => [$e->id => 'Dal '.$e->dal->format('d/m/Y H:i')])" vuoto="No" col="col-md-4" /><x-campo nome="emergenza_numero" etichetta="Numero di emergenza" tipo="number" min="1" col="col-md-4" /><x-campo nome="emergenza_il" etichetta="Registrato il" tipo="datetime-local" col="col-md-4" />@endif
                @unless ($attesa)<x-campo nome="salva_modello" etichetta="Salva come modello con il nome" maxlength="120" />@endunless @unless ($registro)<x-spunta nome="in_rubrica" etichetta="Aggiungi il corrispondente alla rubrica" />@endunless
            </div></details>
        </x-scheda>
        <button class="btn btn-primary">Protocolla</button>@if ($attesa && ! $registro && in_array($dati['mezzo'] ?? '', ['email', 'pec'], true)) <button class="btn btn-outline-primary" name="rispondi" value="1">Protocolla e rispondi</button>@endif <span class="small text-secondary ms-2">Numero, data, oggetto e file non si potranno più cambiare.</span>
    </form>
</x-layout>
