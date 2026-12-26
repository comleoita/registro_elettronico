{{-- Elenco di domande componibile: aggiunta, ordine e rimozione in registro.js. --}}
@php
    $righe = old($nome, collect(\App\Support\Campi::normalizza($campi))->map(fn ($c) => ['opzioni' => implode("\n", $c['opzioni'])] + $c)->all());
    $fissi = collect($campi)->filter(fn ($c) => $c['fisso'] ?? false)->pluck('id')->all();
@endphp
<div data-costruttore>
    <ol class="domande" data-righe>
        @foreach ($righe as $n => $c)@include('moduli.riga', ['n' => $n, 'c' => $c, 'fisso' => in_array($c['id'] ?? '', $fissi, true)])@endforeach
    </ol>
    <template>@include('moduli.riga', ['n' => '__n__', 'c' => [], 'fisso' => false])</template>
    <button type="button" class="btn btn-outline-primary btn-sm" data-aggiungi-riga>Aggiungi una domanda</button>
</div>
