@php
    $classe = $scrutinio->classe;
    $finale = $scrutinio->periodo->finale;
    $nd = ! $modifica;
@endphp
<x-layout :titolo="$alunno->nominativo" :percorso="['Scrutini' => route('scrutini.index'), 'Tabellone '.$classe->nome => route('scrutini.show', $scrutinio)]">
    <x-slot:azioni>
        @if ($precedente)<a class="btn btn-outline-primary btn-sm" href="{{ route('scrutini.alunno', [$scrutinio, $precedente]) }}">Precedente</a>@endif
        @if ($successivo)<a class="btn btn-outline-primary btn-sm" href="{{ route('scrutini.alunno', [$scrutinio, $successivo]) }}">Successivo</a>@endif
        <a class="btn btn-outline-primary btn-sm" href="{{ route('scrutini.pagella', [$scrutinio, $alunno]) }}">Documento PDF</a>
    </x-slot:azioni>
    <div class="numeri"><div><strong>{{ \App\Support\Valutazione::numero($media) }}</strong>Media con comportamento</div><div><strong @class(['insufficiente' => $frequenza['percentuale'] > 25])>{{ \App\Support\Valutazione::numero($frequenza['percentuale'], 1) }}%</strong>Assenze ({{ $frequenza['ore_conteggiate'] }} ore su un limite di {{ $frequenza['limite'] }})</div>@if ($banda)<div><strong>{{ $banda[0] }}-{{ $banda[1] }}</strong>Banda del credito</div>@endif</div>
    @if ($gr = $classe->gruppoDi($alunno))<p>Gruppo <strong>{{ $gr->nome }}</strong>, {{ $gr->denominazione }}.</p>@endif
    @if ($sostegno->isNotEmpty())<p>Docente di sostegno: {{ $sostegno->join(', ') }}. Dato riservato.</p>@endif
    @if ($suggerimento)<div class="alert alert-info"><strong>Indicazione: {{ etichetta('esiti', $suggerimento[0]) }}.</strong> {{ $suggerimento[1] }} La decisione spetta al Consiglio di classe.</div>@endif
    <form method="post" action="{{ route('scrutini.alunno', [$scrutinio, $alunno]) }}">@csrf @method('put')
        <x-scheda titolo="Voti"><x-tabella :colonne="['Materia', 'Proposto', 'Definitivo', 'NC', 'Ore assenza', 'Recupero', ...($scrutinio->differibile() ? ['Prova'] : []), 'Carenze']">
            @foreach ($materie as $m)
                @php($v = $voti[$m->id] ?? null)
                <tr><td>{{ $m->nome }}</td><td @class(['insufficiente' => $v?->proposto && $v->proposto < 6])>{{ $v?->proposto ? \App\Support\Valutazione::finale($v->proposto, $classe->ordine, $m->tipo) : '-' }}</td>
                    <td><select class="{{ $classe->ordine === 'primaria' || $m->aGiudizio() ? '' : 'campo-corto' }}" name="voti[{{ $m->id }}][definitivo]" aria-label="Voto definitivo di {{ $m->nome }}" @disabled($nd)><option value=""></option>@foreach (\App\Support\Valutazione::scala($classe->ordine, $m->tipo) as $k => $n)<option value="{{ $k }}" @selected((int) old("voti.{$m->id}.definitivo", $v?->definitivo) === $k)>{{ $n }}</option>@endforeach</select>@unless ($m->aGiudizio())<label class="aiuto-voto"><input type="hidden" name="voti[{{ $m->id }}][aiuto]" value="0"><input type="checkbox" name="voti[{{ $m->id }}][aiuto]" value="1" @checked($v?->aiuto) @disabled($nd)> 6*</label>@endunless</td>
                    <td><div class="form-check"><input type="checkbox" id="nc{{ $m->id }}" name="voti[{{ $m->id }}][non_classificato]" value="1" @checked($v?->non_classificato) @disabled($nd)><label for="nc{{ $m->id }}"><span class="visually-hidden">Non classificato in {{ $m->nome }}</span></label></div></td>
                    <td><input class="form-control campo-corto" type="number" min="0" name="voti[{{ $m->id }}][ore_assenza]" value="{{ $v?->ore_assenza }}" aria-label="Ore di assenza in {{ $m->nome }}" @disabled($nd)></td>
                    <td><select name="voti[{{ $m->id }}][recupero]" aria-label="Recupero in {{ $m->nome }}" @disabled($nd)><option value=""></option>@foreach (config('registro.tipi_recupero') as $k => $n)<option value="{{ $k }}" @selected(old("voti.{$m->id}.recupero", $v?->recupero) === $k)>{{ $n }}</option>@endforeach</select></td>
                    @if ($scrutinio->differibile())<td><select name="voti[{{ $m->id }}][prova]" aria-label="Prova di recupero in {{ $m->nome }}" @disabled($nd)><option value=""></option>@foreach (config('registro.tipi_prova') as $k => $n)<option value="{{ $k }}" @selected($v?->prova === $k)>{{ $n }}</option>@endforeach</select></td>@endif
                    <td><textarea class="form-control" rows="1" name="voti[{{ $m->id }}][carenze]" aria-label="Carenze in {{ $m->nome }}" @disabled($nd)>{{ $v?->carenze }}</textarea></td></tr>
            @endforeach
        </x-tabella></x-scheda>
        <x-scheda titolo="Comportamento e giudizio"><fieldset @disabled($nd)><div class="row">
            <x-scelta nome="comportamento" etichetta="Comportamento" :opzioni="\App\Support\Valutazione::scala($classe->ordine)" :valore="$esito?->comportamento" vuoto="Da assegnare" col="col-md-3" /><x-area nome="giudizio_comportamento" etichetta="Motivazione del comportamento" :valore="$esito?->giudizio_comportamento" col="col-md-9" righe="2" /><x-area nome="giudizio" etichetta="Giudizio globale" :valore="$esito?->giudizio" />
        </div></fieldset></x-scheda>
        @if ($finale)<x-scheda titolo="Esito"><fieldset @disabled($nd)><div class="row">
            <x-scelta nome="esito" etichetta="Esito" :opzioni="$classe->terminale() ? \Illuminate\Support\Arr::except(config('registro.esiti'), ['ammesso', 'non_ammesso', 'sospeso']) : \Illuminate\Support\Arr::except(config('registro.esiti'), array_merge(['ammesso_esame', 'non_ammesso_esame'], $classe->ordine === 'secondo_grado' ? [] : ['sospeso']))" :valore="$esito?->esito" vuoto="Da deliberare" /><x-scelta nome="votazione" etichetta="Delibera" :opzioni="['unanimita' => 'All\'unanimità', 'maggioranza' => 'A maggioranza']" :valore="$esito?->votazione" vuoto="Non indicata" />
            @if ($classe->haCredito())<x-campo nome="credito" etichetta="Credito scolastico" tipo="number" min="0" max="15" :valore="$esito?->credito ?? (in_array($esito?->esito, ['ammesso', 'ammesso_esame', null]) ? $creditoProposto : null)" col="col-md-3" aiuto="Massimo della banda solo con comportamento da 9." /><x-campo nome="motivazione_credito" etichetta="Motivazione del credito" :valore="$esito?->motivazione_credito" col="col-md-9" />@endif
            <x-spunta nome="deroga_frequenza" etichetta="Deroga motivata al limite di assenze" :valore="$esito?->deroga_frequenza" col="col-12" />
        </div></fieldset></x-scheda>@endif
        @if ($modifica)<button class="btn btn-primary">Salva</button>@endif
    </form>
</x-layout>
