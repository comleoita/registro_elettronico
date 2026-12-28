<div class="row">
    <x-campo nome="nome" etichetta="Nome" :valore="$p?->nome" maxlength="80" required /><x-campo nome="codice" etichetta="Codice meccanografico" :valore="$p?->codice" maxlength="10" aiuto="Quello del plesso, stampato sulle pagelle." />
    <x-campo nome="indirizzo" etichetta="Indirizzo" :valore="$p?->indirizzo" maxlength="150" /><x-campo nome="comune" etichetta="Comune" :valore="$p?->comune" maxlength="100" />
    <x-campo nome="telefono" etichetta="Telefono" :valore="$p?->telefono" maxlength="30" /><x-campo nome="email" etichetta="Email" tipo="email" :valore="$p?->email" maxlength="150" />
    <x-scelta nome="responsabile_id" etichetta="Docente responsabile del plesso" :opzioni="$docenti" :valore="$p?->responsabile_id" vuoto="Da nominare" />
    <div class="col-md-6 mb-4"><fieldset><legend class="h6">Ordini di scuola</legend>@foreach (\App\Support\TipoScuola::ordini() as $k => $n)<x-spunta nome="ordini[]" :val="$k" :etichetta="$n" :valore="in_array($k, $p->ordini ?? [], true)" col="" />@endforeach</fieldset></div>
    <div class="col-12 mb-3"><details @if ($p?->ore) open @endif><summary>Questo plesso ha un suo orario di inizio e fine delle ore</summary><p class="small text-secondary mt-2">Lascia vuoto per usare quello della scuola.</p>
        <x-tabella :colonne="['Ora', 'Inizio', 'Fine']">@foreach ($ore as $i => $o)<tr><td>{{ $o->numero }}ª</td>@foreach (['inizio', 'fine'] as $c)<td><input class="form-control" style="max-width:9rem" type="time" name="ore[{{ $i }}][{{ $c }}]" value="{{ $p->ore[$i][$c] ?? '' }}" aria-label="{{ ucfirst($c) }} della {{ $o->numero }}ª ora"></td>@endforeach</tr>@endforeach</x-tabella></details></div>
</div><button class="btn btn-primary btn-sm">Salva</button>
