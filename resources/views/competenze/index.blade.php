@use('App\Services\Competenze')
@php($righe = Competenze::righe($modello))
@php($breve = ['alfabetica' => 'Alfab.', 'inglese' => 'Inglese', 'seconda_lingua' => '2ª lingua', 'lingua1' => 'Lingua 1', 'lingua2' => 'Lingua 2', 'lingua3' => 'Lingua 3', 'matematica' => 'Matem.', 'digitale' => 'Digitale', 'personale' => 'Personale', 'cittadinanza' => 'Cittad.', 'imprenditoriale' => 'Imprend.', 'culturale' => 'Cultur.'])
<x-layout :titolo="'Competenze '.$s->classe->nome" :percorso="['Scrutini' => route('scrutini.index'), 'Scrutinio '.$s->classe->nome => route('scrutini.show', $s)]">
    <x-slot:azioni>
        @if ($modifica)<x-azione :url="route('competenze.proponi', $s)" conferma="Inserire i livelli proposti dove mancano? I livelli già scelti non cambiano." classe="btn btn-primary btn-sm">Proponi i livelli mancanti</x-azione>@endif
        <a class="btn btn-outline-primary btn-sm" href="{{ route('competenze.stampa', $s) }}">Stampa tutte</a>
    </x-slot:azioni>
    <p>{{ config("competenze.modelli.$modello.nome") }}. Livelli: @foreach (config('competenze.livelli') as $k => $n)<strong>{{ $k }}</strong> {{ mb_strtolower($n) }}{{ $loop->last ? '.' : ', ' }}@endforeach I livelli proposti nascono dai voti di scrutinio e sono solo un aiuto: decide il consiglio di classe.</p>
    @if ($s->pubblicato_il)<div class="alert alert-info">Lo scrutinio è pubblicato: per modificare le certificazioni la dirigenza deve revocare la pubblicazione.</div>@elseif ($s->chiuso() && ! $modifica)<div class="alert alert-info">Lo scrutinio è chiuso: può correggere solo la dirigenza.</div>@endif
    <x-tabella :colonne="['Studente', ...array_map(fn ($k) => $breve[$k], array_keys($righe)), 'Stato']" class="tabellone" vuoto="Nessuno studente da scrutinare.">
        @foreach ($alunni as $a)@php($c = $certificazioni[$a->id])<tr><td><a href="{{ route('competenze.edit', [$s, $a]) }}">{{ $a->nominativo }}</a></td>@foreach ($righe as $k => $r)<td title="{{ Competenze::nomeRiga($k, $r) }}">{{ $c->livelli[$k] ?? '' }}</td>@endforeach<td>{{ $mancanti[$a->id] ? 'da completare' : 'completa' }}</td></tr>@endforeach
    </x-tabella>
    @if ($rilascia)
        <x-scheda titolo="A chi si rilascia">
            <p>{{ $modello === 'primo_ciclo' ? 'Al termine del primo ciclo la certificazione spetta a chi supera l\'esame di Stato: segna gli studenti dopo l\'esame.' : (Competenze::aRichiesta($s->classe) ? 'Al primo anno si rilascia solo a chi la chiede.' : 'Togli la spunta a chi non deve riceverla.') }} Le famiglie la vedono quando è completa e lo scrutinio è pubblicato.</p>
            <form method="post" action="{{ route('competenze.rilascio', $s) }}" data-gruppo-caselle>@csrf<div class="scelta-alunni mb-3">@foreach ($alunni as $a)<label><input type="checkbox" name="alunni[]" value="{{ $a->id }}" @checked($certificazioni[$a->id]->da_rilasciare)> {{ $a->nominativo }}</label>@endforeach</div>
                <button type="button" class="btn btn-outline-primary btn-sm" data-tutti>Seleziona tutti</button> <button class="btn btn-primary btn-sm">Salva</button></form>
        </x-scheda>
    @endif
    @if ($modello === 'primo_ciclo')<p class="small text-secondary">Le sezioni con gli esiti delle prove nazionali di italiano, matematica e inglese sono redatte da INVALSI e si allegano a parte.</p>@endif
</x-layout>
