<x-layout :titolo="$f::nome()" :percorso="['Scambio con il SIDI' => route('sidi.index')]">
    <p>{{ $f::descrizione() }}</p>
    <x-scheda titolo="Classi" id="classi">
        @if ($ammesse->isEmpty())<p class="mb-0">Quest'anno non ci sono classi per questo file.</p>@else
        <form method="get"><input type="hidden" name="scelta" value="1">
            @if ($scuole->count() > 1)<div class="row"><x-scelta nome="scuola" etichetta="Codice meccanografico" :opzioni="$scuole->combine($scuole)" :valore="$scuola" aiuto="Va preparato un file per ogni codice." /></div>@else<input type="hidden" name="scuola" value="{{ $scuola }}">@endif
            <div class="scelta-classi">@foreach ($ammesse as $c)<x-spunta nome="classi[]" :etichetta="$c->nome" :val="$c->id" :valore="$scelte->contains('id', $c->id)" col="" />@endforeach</div>
            <button class="btn btn-outline-primary btn-sm mt-3">Aggiorna il controllo</button></form>@endif
    </x-scheda>
    <x-scheda titolo="Controllo">
        <p><strong>{{ $f->alunni }}</strong> {{ $f->alunni === 1 ? 'studente pronto' : 'studenti pronti' }}, <strong>{{ count($f->esclusi) }}</strong> {{ count($f->esclusi) === 1 ? 'escluso' : 'esclusi' }}.</p>
        @if ($f->blocchi)<div class="alert alert-warning"><p class="mb-2"><strong>Prima di preparare il file:</strong></p><ul class="mb-0">@foreach ($f->blocchi as $t => $url)<li><a href="{{ $url }}">{{ $t }}</a></li>@endforeach</ul></div>@endif
        @foreach ($f->avvisi as $a)<p>{{ $a }}</p>@endforeach
        <form method="post" action="{{ route('sidi.file.scarica', $codice) }}">@csrf<input type="hidden" name="scelta" value="1"><input type="hidden" name="scuola" value="{{ $scuola }}">
            @foreach ($scelte as $c)<input type="hidden" name="classi[]" value="{{ $c->id }}">@endforeach
            <button class="btn btn-primary" @disabled($f->blocchi)>Prepara e scarica il file</button>
            @foreach ($f->strutture as $n => $s)@if ($s['righe'])<button class="btn btn-link btn-sm" name="righe" value="{{ $n }}">Righe in Excel{{ count($f->strutture) > 1 ? ': '.['Scuola', 'Studenti', 'Iscrizioni'][$loop->index] : '' }}</button>@endif @endforeach
        </form>
        @if ($f->esclusi && ! $f->blocchi)<p class="small text-secondary mt-3 mb-0">Gli esclusi non sono nel file: puoi correggerli e prepararne un altro.</p>@endif
    </x-scheda>
    @if ($f->esclusi)<x-scheda titolo="Studenti esclusi" id="esclusi">
        @php($frequenti = collect($f->esclusi)->flatMap(fn ($e) => $e['errori'])->countBy()->sortDesc())
        <ul>@foreach ($frequenti->take(8) as $e => $n)<li>{{ $e }}: {{ $n }}</li>@endforeach</ul>
        <details><summary>Elenco</summary><x-tabella :colonne="['Studente', 'Classe', 'Che cosa manca']">
            @foreach ($f->esclusi as $e)<tr><td><a href="{{ route('alunni.edit', $e['alunno']) }}">{{ $e['alunno']->nominativo }}</a></td><td>{{ $e['classe']->nome }}</td><td>{{ implode('; ', $e['errori']) }}</td></tr>@endforeach</x-tabella></details>
    </x-scheda>@endif
</x-layout>
