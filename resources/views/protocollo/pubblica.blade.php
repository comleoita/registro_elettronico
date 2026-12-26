{{-- Finestra "Pubblica" della registrazione. --}}
@php($scelto = old('posto', \App\Services\Pubblicazioni::proposta($r)))
<x-modale id="modale-pubblica" titolo="Pubblica sul sito" :azione="route('protocollo.pubblica', $r)" salva="Pubblica" :apri="request()->boolean('pubblica')">
    <div class="col-12"><div class="alert alert-warning">Prima controlla che i file non contengano dati personali da non diffondere. Se serve una copia con omissis, aggiungila ai file della registrazione e scegli quella.</div></div>
    <div class="col-12"><div class="form-group"><div class="select-wrapper"><label class="active" for="posto">Dove *</label><select id="posto" name="posto" required><option value="">Scegli</option>
        <optgroup label="Albo online">@foreach (config('sito.albo') as $v)<option value="albo:{{ $v }}" @selected($scelto === "albo:$v")>Albo: {{ $v }}</option>@endforeach</optgroup>
        @foreach (config('sito.trasparenza') as $s => [$voci, $scuole])@if ($scuole)<optgroup label="Trasparenza: {{ $s }}">@foreach ([$s, ...$voci] as $v)<option value="trasparenza:{{ $v }}" @selected($scelto === "trasparenza:$v")>{{ $v }}</option>@endforeach</optgroup>@endif @endforeach
    </select></div></div></div>
    <x-campo nome="titolo" etichetta="Titolo pubblico" :valore="$r->oggetto" maxlength="300" col="col-12" required />
    <x-campo nome="dal" etichetta="Dal" tipo="date" :valore="today()" required /><x-campo nome="al" etichetta="Fino al" tipo="date" aiuto="Vuoto: 15 giorni per l'albo, 5 anni per la trasparenza." />
    <fieldset class="col-12"><legend class="h6">File da pubblicare</legend>@foreach ($r->documenti as $d)<x-spunta nome="documenti[]" :etichetta="$d->nome" :val="$d->id" :valore="old('_modale') === 'modale-pubblica' ? in_array($d->id, (array) old('documenti')) : $d->principale" col="mb-2" />@endforeach</fieldset>
</x-modale>
