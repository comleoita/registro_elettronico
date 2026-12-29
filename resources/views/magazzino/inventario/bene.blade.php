@use('App\Models\Inventario\Registro')
@use('App\Models\Inventario\Variazione')
@use('App\Models\Inventario\Discarico')
@use('App\Services\Inventario')
@use('App\Services\Magazzino')
<x-scheda titolo="Inventario">
    <dl class="row">
        <dt class="col-sm-3">Numero d'inventario</dt><dd class="col-sm-9"><strong>{{ $b->numero_inventario }}</strong></dd>
        <dt class="col-sm-3">Registro</dt><dd class="col-sm-9"><a href="{{ route('magazzino.inventario.registro', $b->registro_id) }}">{{ $b->registro->nome }}</a>, iscritto il @giorno($b->inventariato_il)</dd>
        <dt class="col-sm-3">Provenienza</dt><dd class="col-sm-9">{{ Inventario::PROVENIENZE[$b->provenienza][0] ?? '-' }}{{ $b->titolo_provenienza ? ': '.$b->titolo_provenienza : '' }}</dd>
        <dt class="col-sm-3">Valore</dt><dd class="col-sm-9">{{ Magazzino::euro($b->valore) }}</dd>
        @if ($b->quantita > 1)<dt class="col-sm-3">Quantità</dt><dd class="col-sm-9">{{ $b->quantita }}</dd>@endif
        @if ($b->universalita)<dt class="col-sm-3">Insieme</dt><dd class="col-sm-9">{{ $b->universalita }}</dd>@endif
        @foreach (Registro::DETTAGLI[$b->registro->categoria] as $k => [$etichetta, $tipo])
            @if (($b->dettagli[$k] ?? '') !== '')<dt class="col-sm-3">{{ $etichetta }}</dt><dd class="col-sm-9">{{ $tipo === 'date' ? \Illuminate\Support\Carbon::parse($b->dettagli[$k])->format('d/m/Y') : $b->dettagli[$k] }}</dd>@endif
        @endforeach
    </dl>
    <x-tabella :colonne="['Data', 'Scrittura', 'Causale', 'Valore']">
        @foreach ($b->variazioni as $v)<tr><td>@giorno($v->data)</td><td>{{ Variazione::TIPI[$v->tipo] }} (n. {{ $v->numero }})</td><td>{{ $v->causale }}</td><td class="text-nowrap">{{ Magazzino::euro($v->valore) }}</td></tr>@endforeach
    </x-tabella>
    @if (! $b->dismesso_il)
        @can('tiene-inventario')
            <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-correggi">Correggi</button><button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-discarico">Prepara il discarico</button>@if ($b->variazioni->count() === 1)<button type="button" class="btn btn-outline-danger btn-sm" data-modale="#modale-annulla">Annulla l'iscrizione</button>@endif</div>
        @endcan
    @endif
</x-scheda>
@if (! $b->dismesso_il)
    @can('tiene-inventario')
        <x-modale id="modale-correggi" titolo="Correggi i dati inventariati" :azione="route('magazzino.inventario.correggi', $b)" salva="Registra la correzione" larga>
            <p class="col-12">La scrittura sbagliata resta e questa la spiega.</p>
            <x-campo nome="nome" etichetta="Descrizione" :valore="$b->nome" maxlength="150" required col="col-12" /><x-campo nome="seriale" etichetta="Matricola" :valore="$b->seriale" maxlength="100" /><x-campo nome="quantita" etichetta="Quantità" tipo="number" min="1" step="1" :valore="$b->quantita" required />
            @if ($b->registro->categoria !== 'valori')<x-campo nome="valore" etichetta="Valore (€)" tipo="number" min="0" step="0.01" :valore="$b->valore" required />@endif
            <x-campo nome="acquistato_il" etichetta="Data di acquisto" tipo="date" :valore="$b->acquistato_il" :max="today()->format('Y-m-d')" />
            <x-scelta nome="provenienza" etichetta="Provenienza" :opzioni="array_map(fn ($p) => $p[0], Inventario::PROVENIENZE)" :valore="$b->provenienza" required /><x-campo nome="titolo_provenienza" etichetta="Fattura, atto o contratto" :valore="$b->titolo_provenienza" maxlength="200" />
            <x-campo nome="universalita" etichetta="Insieme" :valore="$b->universalita" maxlength="200" col="col-12" />
            @foreach (Registro::DETTAGLI[$b->registro->categoria] as $k => [$etichetta, $tipo, $serve])<x-campo :nome="'dettagli['.$k.']'" :etichetta="$etichetta.($serve ? ' *' : '')" :tipo="$tipo" :valore="$b->dettagli[$k] ?? null" :step="$tipo === 'number' ? '0.01' : null" />@endforeach
            <x-campo nome="motivo" etichetta="Motivo della correzione" maxlength="200" required /><x-campo nome="data" etichetta="Data" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" required />
        </x-modale>
        <x-modale id="modale-discarico" titolo="Prepara il discarico" :azione="route('magazzino.inventario.discarichi.store')" salva="Prepara la bozza"><input type="hidden" name="beni[]" value="{{ $b->id }}"><x-scelta nome="causa" etichetta="Perché esce dall'inventario" :opzioni="Discarico::CAUSE" valore="inservibile" col="col-12" required /></x-modale>
        <x-modale id="modale-annulla" titolo="Annulla l'iscrizione" :azione="route('magazzino.inventario.annulla', $b)" salva="Annulla l'iscrizione"><p class="col-12">Solo per un bene iscritto per errore. Il numero resta occupato e il bene non è più in uso.</p><x-campo nome="motivo" etichetta="Motivo" maxlength="150" required col="col-12" /><x-campo nome="data" etichetta="Data" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" required /></x-modale>
    @endcan
@endif
