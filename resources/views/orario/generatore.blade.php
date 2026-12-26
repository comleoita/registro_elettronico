@php($errori = collect($controlli)->where(0, 'errore'))
<x-layout titolo="Genera l'orario" :percorso="['Orario' => route('orari')]">
    @include('orario.passi')
    <div class="numeri">@foreach ($numeri as $n => $v)<div><strong>{{ $v }}</strong>{{ $n }}</div>@endforeach</div>
    <x-scheda titolo="Regole generali"><form method="post" action="{{ route('orario.regole') }}">@csrf @method('put')
        <fieldset class="mb-3"><legend class="h6">Giorni di lezione</legend><div class="row">@foreach (config('registro.giorni') as $g => $n)<x-spunta nome="giorni[]" :val="$g" :etichetta="$n" :valore="in_array($g, $regole['giorni'])" col="col-6 col-md-2" />@endforeach</div></fieldset>
        <div class="row"><x-campo nome="max_giorno" etichetta="Ore al giorno per docente" tipo="number" min="1" max="12" :valore="$regole['max_giorno']" col="col-md-4" required /><x-campo nome="max_consecutive" etichetta="Ore consecutive" tipo="number" min="1" max="12" :valore="$regole['max_consecutive']" col="col-md-4" required /><x-campo nome="max_buche" etichetta="Ore buche a settimana" tipo="number" min="0" max="20" :valore="$regole['max_buche']" col="col-md-4" required aiuto="Si cerca di non superarle." />
            <x-spunta nome="cambio_sede" etichetta="Un'ora libera quando il docente cambia sede" :valore="$regole['cambio_sede']" /><x-spunta nome="orario_pubblico" etichetta="Orario visibile anche senza accesso" :valore="impostazione('orario_pubblico', '1') === '1'" /></div>
        <button class="btn btn-outline-primary btn-sm mt-3">Salva le regole</button></form></x-scheda>
    @if ($controlli)<x-scheda titolo="Da controllare">
        @if ($errori->isNotEmpty())<div class="alert alert-danger"><p>Con questi problemi un orario completo è impossibile:</p><ul class="mb-0">@foreach ($errori as $c)<li>{{ $c[1] }}</li>@endforeach</ul></div>@endif
        @if ($errori->count() < count($controlli))<details @if ($errori->isEmpty()) open @endif><summary>Avvisi ({{ count($controlli) - $errori->count() }})</summary><ul class="mb-0 mt-2">@foreach (collect($controlli)->where(0, 'avviso') as $c)<li>{{ $c[1] }}</li>@endforeach</ul></details>@endif
    </x-scheda>@endif
    <x-scheda titolo="Nuova bozza">
        <form method="post" action="{{ route('orario.genera') }}" data-attesa="Calcolo in corso">@csrf<div class="row"><x-campo nome="nome" etichetta="Nome" maxlength="80" :valore="'Bozza del '.now()->format('d/m/Y')" /><x-scelta nome="secondi" etichetta="Tempo massimo" :opzioni="[10 => '10 secondi', 30 => '30 secondi', 60 => '1 minuto', 120 => '2 minuti']" valore="30" aiuto="Se finisce prima, si ferma da solo." /></div>
            <button class="btn btn-primary" @disabled($errori->isNotEmpty())>Genera</button></form>
        <p class="small text-secondary mt-3 mb-0">{{ $bloccate ? "$bloccate ore bloccate dell'orario in uso resteranno al loro posto. " : '' }}L'orario pubblicato non cambia finché non pubblichi la bozza.@if ($pubblicate) <x-azione :url="route('orario.copia')" classe="btn btn-link btn-xs p-0">Crea una bozza dall'orario in uso</x-azione>@endif</p>
    </x-scheda>
    <x-scheda titolo="Bozze"><x-tabella :colonne="['Nome', 'Creata', 'Ore collocate', 'Mancanti', 'Ore buche', '']" vuoto="Nessuna bozza.">
        @foreach ($versioni as $v)<tr><td><a href="{{ route('orario.versione', $v) }}">{{ $v->nome }}</a>@if ($v->pubblicata_il) <span class="badge bg-success">pubblicata</span>@endif</td><td>{{ $v->created_at->format('d/m/Y H:i') }}</td><td>{{ $v->esito['collocate'] ?? '' }}</td><td @class(['insufficiente' => count($v->esito['mancanti'] ?? []) > 0])>{{ count($v->esito['mancanti'] ?? []) }}</td><td>{{ $v->esito['buche'] ?? '' }}</td><td><x-azione :url="route('orario.elimina', $v)" metodo="delete" conferma="Eliminare la bozza?" classe="btn btn-link btn-xs">Elimina</x-azione></td></tr>@endforeach
    </x-tabella></x-scheda>
</x-layout>
