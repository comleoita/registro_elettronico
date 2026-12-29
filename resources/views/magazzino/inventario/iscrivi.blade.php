@use('App\Models\Magazzino\Bene')
@use('App\Models\Inventario\Registro')
@use('App\Services\Inventario')
<x-layout titolo="Iscrivi in inventario" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index')]">
    @if ($avviso)<div class="alert alert-warning">{{ $avviso }}</div>@endif
    <form class="row align-items-end">
        <x-scelta nome="categoria" etichetta="In quale inventario" :opzioni="Registro::CATEGORIE" :valore="$categoria" col="col-md-4" data-invia />
        @if ($rilievo)<input type="hidden" name="rilievo" value="{{ $rilievo->id }}">@endif
        <x-campo nome="codice" etichetta="Già nel magazzino? Numero del bene" :valore="$bene?->codice" col="col-md-5" list="da-iscrivere" autocomplete="off" aiuto="Lascia vuoto per un bene nuovo." />
        <datalist id="da-iscrivere">@foreach ($daIscrivere as $b)<option value="{{ $b->codice }}">{{ $b->nome }}</option>@endforeach</datalist>
        <div class="col-md-3 mb-4"><button class="btn btn-outline-primary btn-sm">Usa questa scelta</button></div>
    </form>

    <form method="post" action="{{ route('magazzino.inventario.store') }}">@csrf
        <input type="hidden" name="categoria" value="{{ $categoria }}">@if ($bene)<input type="hidden" name="bene_id" value="{{ $bene->id }}">@endif @if ($rilievo)<input type="hidden" name="rilievo_id" value="{{ $rilievo->id }}">@endif
        <x-scheda :titolo="$bene ? 'Bene '.$bene->codice : 'Il bene'"><div class="row">
            <x-campo nome="nome" etichetta="Descrizione" :valore="$bene?->nome ?? $rilievo?->descrizione" maxlength="150" required col="col-12" />
            <x-campo nome="categoria_bene" etichetta="Categoria del bene" :valore="$bene?->categoria" maxlength="60" list="categorie-beni" aiuto="Serve per l'ammortamento, per esempio Informatica." /><x-campo nome="seriale" etichetta="Matricola" :valore="$bene?->seriale" maxlength="100" autocomplete="off" />
            <x-scelta nome="aula_id" etichetta="Aula o laboratorio" :opzioni="$aule" :valore="$bene?->aula_id ?? $rilievo?->aula_id" vuoto="Nessuna" /><x-campo nome="posto" etichetta="Posto" :valore="$bene?->posto" maxlength="100" />
            <x-scelta nome="stato" etichetta="Stato" :opzioni="Bene::STATI" :valore="$bene?->stato ?? $rilievo?->stato ?? 'buono'" required />
            @if ($categoria !== 'valori')<x-campo nome="valore" etichetta="Valore di ogni bene (€)" tipo="number" min="0" step="0.01" :valore="$bene?->valore" required />@endif
            <x-campo nome="acquistato_il" etichetta="Data di acquisto" tipo="date" :valore="$bene?->acquistato_il" :max="today()->format('Y-m-d')" /><x-campo nome="fornitore" etichetta="Fornitore" :valore="$bene?->fornitore" maxlength="150" />
            @foreach (Registro::DETTAGLI[$categoria] as $k => [$etichetta, $tipo, $serve])
                <x-campo :nome="'dettagli['.$k.']'" :etichetta="$etichetta.($serve ? ' *' : '')" :tipo="$tipo" :valore="$bene?->dettagli[$k] ?? null" :step="$tipo === 'number' ? '0.01' : null" />
            @endforeach
            @if ($categoria === 'valori')<p class="col-12 small text-secondary">Il valore del titolo si calcola da solo: il prezzo di borsa se è più basso del nominale, altrimenti il nominale.</p>@endif
        </div></x-scheda>
        <x-scheda titolo="Iscrizione"><div class="row">
            <x-scelta nome="provenienza" etichetta="Provenienza" :opzioni="array_map(fn ($p) => $p[0].' - valore: '.mb_strtolower($p[1]), Inventario::PROVENIENZE)" valore="acquisto" required />
            <x-campo nome="titolo_provenienza" etichetta="Fattura, atto o contratto" maxlength="200" />
            <x-campo nome="universalita" etichetta="Fa parte di un insieme?" maxlength="200" col="col-12" aiuto="Per esempio Arredi dell'aula 1. Serve per i pezzi fino a {{ Bene::SOGLIA }} euro di un insieme che vale di più." />
            <x-campo nome="data" etichetta="Data di iscrizione" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" required />
            @if (! $bene && ! $rilievo)<x-campo nome="quanti" etichetta="Quanti beni uguali" tipo="number" min="1" max="100" step="1" valore="1" aiuto="Ognuno riceve il suo numero." />@endif
            <x-area nome="note" etichetta="Note" :valore="$bene?->note ?? $rilievo?->note" righe="2" maxlength="500" />
        </div>
        <details @if (old('concedente')) open @endif><summary class="mb-3">Il bene è di un altro ente</summary><div class="row">
            <p class="col-12 small text-secondary">Scegli la provenienza "Concesso da un altro ente": il bene va in un inventario separato.</p>
            <x-campo nome="concedente" etichetta="Ente che lo concede" maxlength="150" list="concedenti" /><x-campo nome="titolo_concessione" etichetta="Atto di concessione" maxlength="200" aiuto="Richiesto la prima volta per quell'ente." />
            <x-area nome="disposizioni" etichetta="Disposizioni dell'ente" righe="2" maxlength="1000" />
        </div></details></x-scheda>
        <datalist id="categorie-beni">@foreach ($categorie as $c)<option value="{{ $c }}"></option>@endforeach</datalist><datalist id="concedenti">@foreach ($concedenti as $c)<option value="{{ $c }}"></option>@endforeach</datalist>
        <button class="btn btn-primary">Iscrivi in inventario</button>
    </form>
</x-layout>
