@php($scrive = auth()->user()->dirigenza())
<x-layout titolo="Tetti di spesa" :percorso="['Libri di testo' => route('libri.index')]">
    <link rel="stylesheet" href="{{ risorsa('css/libri.css') }}">
    <form class="row align-items-end"><x-scelta nome="anno" etichetta="Anno scolastico" :opzioni="$anni" :valore="$anno" col="col-md-3" data-invia /></form>
    <p>@if ($tetti['anno'] === $anno)Importi in vigore per il {{ $anni[$anno] }}@if ($anno === config('libri.anno')), dal {{ config('libri.fonte') }}@endif.@else Per il {{ $anni[$anno] }} sono proposti gli importi del {{ $tetti['anno'] }}/{{ $tetti['anno'] + 1 }}: quando esce il nuovo decreto, scrivi qui quelli aggiornati.@endif Le riduzioni del 10% e del 30% si applicano da sole, in base alla versione dei libri.</p>
    <form method="post" action="{{ route('libri.tetti') }}">@csrf @method('put')<input type="hidden" name="anno" value="{{ $anno }}">
        <x-tabella class="tetti" :colonne="['Percorso', '1° anno', '2° anno', '3° anno', '4° anno', '5° anno']">@foreach (config('libri.tetti') as $k => [$nome, $importi])<tr><th scope="row">{{ $nome }}</th>@for ($i = 1; $i <= 5; $i++)<td>@if ($i <= count($importi))<input class="form-control form-control-sm" type="number" step="0.01" min="0" name="importi[{{ $k }}][{{ $i }}]" value="{{ $tetti['importi'][$k][$i] ?? '' }}" aria-label="{{ $nome }}, anno {{ $i }}" @disabled(! $scrive)>@endif</td>@endfor</tr>@endforeach</x-tabella>
        <div class="row mt-4"><x-campo nome="incremento" etichetta="Incremento massimo del tetto, in percentuale" tipo="number" step="0.1" min="0" max="100" :valore="$incremento" required :disabled="! $scrive" aiuto="Va motivato dal collegio e approvato dal consiglio di istituto." />
            <x-spunta nome="copertine" etichetta="Cerca copertine e dati dei libri in rete" :valore="$servizi" :disabled="! $scrive" aiuto="Copertine da biblioteche.cloud e Open Library, dati dal catalogo nazionale delle biblioteche (SBN) e da Open Library. Ai servizi arriva solo l'ISBN o il testo cercato." /></div>
        @if ($scrive)<button class="btn btn-primary">Salva</button>@endif</form>
</x-layout>
