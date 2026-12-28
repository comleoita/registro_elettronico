@php
    $classe = $e->tipo === 'classe';
    $secondo = \App\Services\Elezioni::grado() === 'secondo';
    $ora = fn ($d) => $d?->format('Y-m-d\TH:i');
    $componenti = array_filter(config("elezioni.tipi.{$e->tipo}.componenti"), fn ($c) => $c !== 'studenti' || $secondo);
@endphp
<x-layout :titolo="$e->exists ? 'Modifica elezione' : config('elezioni.tipi.'.$e->tipo.'.nome')" :percorso="['Elezioni' => route('elezioni.index')]">
    <form method="post" action="{{ $e->exists ? route('elezioni.update', $e) : route('elezioni.store') }}">@csrf @if ($e->exists) @method('put') @endif
        <input type="hidden" name="tipo" value="{{ $e->tipo }}">
        <x-scheda titolo="Quando si vota"><div class="row">
            <x-campo nome="titolo" etichetta="Titolo" :valore="$e->titolo" maxlength="150" col="col-12" required />
            <x-campo nome="apre" etichetta="Inizio del voto" tipo="datetime-local" :valore="$ora($e->apre)" required />
            <x-campo nome="chiude" etichetta="Fine del voto" tipo="datetime-local" :valore="$ora($e->chiude)" required />
        </div>
        @if ($classe)<p class="small mb-0">Entro il 31 ottobre. Le famiglie vanno avvisate almeno 8 giorni prima, con l'assemblea che precede il voto.</p>
        @elseif ($e->tipo === 'istituto')<p class="small mb-0">Il giorno lo fissa l'Ufficio scolastico regionale: di norma una domenica dalle 8 alle 12 e il lunedì dalle 8 alle 13:30.</p>@endif</x-scheda>
        <x-scheda titolo="Come si vota"><div class="come-si-vota"><fieldset class="domanda mb-0"><legend class="visually-hidden">Come si vota</legend>
            @foreach (config('elezioni.modi') as $k => $m)<label><input type="radio" name="modo_voto" value="{{ $k }}" @checked(old('modo_voto', $e->modo_voto) === $k)> <span><strong>{{ $m['nome'] }}.</strong> {{ $m['descrizione'] }}</span></label>@endforeach
        </fieldset>
        <div class="row documento-seggio"><x-spunta nome="chiede_documento" etichetta="Richiedere, per il voto in presenza, il numero di un documento di identità?" :valore="$e->chiede_documento" col="col-12" /></div></div></x-scheda>
        <x-scheda titolo="Chi vota"><div class="row">
            @foreach ($componenti as $c)
                @if ($classe)<x-spunta :nome="'posti['.$c.']'" :etichetta="config('elezioni.componenti')[$c]" :valore="(bool) old('posti.'.$c, $posti[$c] ?? 0)" col="col-md-4" />
                @else<x-campo :nome="'posti['.$c.']'" :etichetta="config('elezioni.componenti')[$c].': posti'" tipo="number" min="0" max="30" :valore="$posti[$c] ?? 0" col="col-6 col-md-3" />@endif
            @endforeach
        </div>
        @if (! $classe)<p class="small mb-0">I posti proposti sono quelli {{ $e->tipo === 'garanzia' ? 'previsti di norma: conta il regolamento di istituto' : 'previsti dalla legge per la scuola' }}. Con 0 la componente non vota.</p>
        @else<div class="d-flex justify-content-between align-items-center mt-3"><h3 class="h6 mb-0">Classi</h3><button type="button" class="btn btn-link btn-xs" data-spunta-elenco="#classi-voto">Tutte o nessuna</button></div>
            @php($segnate = array_map('intval', old('classi', $scelte ?? $classi->pluck('id')->all())))
            <div class="elenco-spunte" id="classi-voto"><div class="row">@foreach ($classi as $c)<x-spunta nome="classi[]" :val="$c->id" :etichetta="$c->nome" :valore="in_array($c->id, $segnate, true)" col="col-6 col-md-3" />@endforeach</div></div>@endif</x-scheda>
        <details class="scheda pannello" @if ($errors->any()) open @endif><summary class="h5 mb-0">Altre scelte</summary><div class="pt-4"><div class="row">
            @if (! $classe)<x-campo nome="liste_dal" etichetta="Candidature dal" tipo="datetime-local" :valore="$ora($e->liste_dal)" aiuto="Vuoto: dalle 9 del ventesimo giorno prima del voto." /><x-campo nome="liste_fino" etichetta="Candidature fino al" tipo="datetime-local" :valore="$ora($e->liste_fino)" aiuto="Vuoto: fino alle 12 del quindicesimo giorno prima." />@endif
            <x-campo nome="regolamento" etichetta="Regolamento o delibera sul voto elettronico" :valore="$e->regolamento" maxlength="300" col="col-12" aiuto="Esempio: Regolamento di istituto, art. 12, delibera n. 5 del 10/09/2026. Compare nel manifesto e nel verbale." />
            @foreach (\App\Models\Elezioni\Elezione::MODELLI as $m)<x-modello :tipo="$m" :nome="'modelli['.$m.']'" :etichetta="'Modello: '.mb_strtolower(\App\Models\Modello::TIPI[$m][0])" :valore="$e->modelli[$m] ?? null" />@endforeach
            <x-spunta nome="suppletiva" etichetta="Elezioni suppletive: chi è già in carica resta" :valore="$e->suppletiva" col="col-12" />
        </div></div></details>
        <button class="btn btn-primary">{{ $e->exists ? 'Salva' : 'Continua' }}</button>
    </form>
</x-layout>
