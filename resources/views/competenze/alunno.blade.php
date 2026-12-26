@use('App\Services\Competenze')
@php($livelli = config('competenze.livelli'))
<x-layout :titolo="'Competenze di '.$alunno->nominativo" :percorso="['Competenze '.$s->classe->nome => route('competenze.index', $s)]">
    <x-slot:azioni>@if ($precedente)<a class="btn btn-outline-primary btn-sm" href="{{ route('competenze.edit', [$s, $precedente]) }}">Precedente</a>@endif @if ($successivo)<a class="btn btn-outline-primary btn-sm" href="{{ route('competenze.edit', [$s, $successivo]) }}">Successivo</a>@endif <a class="btn btn-outline-primary btn-sm" href="{{ route('competenze.pdf', [$s, $alunno]) }}">PDF</a></x-slot:azioni>
    <form method="post" action="{{ route('competenze.update', [$s, $alunno]) }}">@csrf @method('put')<fieldset @disabled(! $modifica)>
        <x-scheda titolo="Livelli raggiunti"><x-tabella :colonne="['Competenza chiave', 'Descrizione', 'Livello']">
            @foreach ($modello['righe'] as $k => $r)
                <tr><th scope="row">{{ $r[0] }}</th><td>@foreach ($r[1] as $t)<p class="mb-1 small">{{ $t }}</p>@endforeach @isset($r['lingua'])<input class="form-control" name="lingue[{{ $k }}]" value="{{ old("lingue.$k", $c->lingue[$k] ?? '') }}" maxlength="40" placeholder="Lingua" aria-label="{{ Competenze::nomeRiga($k, $r) }}: quale">@endisset</td>
                    <td>@empty($r['senza_livello'])<select name="livelli[{{ $k }}]" class="scelta-livello" aria-label="Livello: {{ Competenze::nomeRiga($k, $r) }}"><option value="">Scegli</option>@foreach ($livelli as $l => $n)<option value="{{ $l }}" @selected(old("livelli.$k", $c->livelli[$k] ?? '') === $l)>{{ $l }} - {{ $n }}</option>@endforeach</select>@if (isset($proposte[$k]) && ($c->livelli[$k] ?? null) !== $proposte[$k])<small class="text-secondary d-block text-nowrap">Proposta dai voti: {{ $proposte[$k] }}</small>@endif @endempty</td></tr>
            @endforeach
        </x-tabella></x-scheda>
        <x-scheda titolo="Altre informazioni"><div class="row"><x-area nome="altre_competenze" etichetta="Competenze significative in attività scolastiche o extrascolastiche" :valore="$c->altre_competenze" maxlength="1000" />
            @if ($alunno->bes === 'L104' || $c->nota)<x-area nome="nota" etichetta="Nota esplicativa collegata al PEI" :valore="$c->nota" righe="4" maxlength="3000" aiuto="Facoltativa: rapporta gli enunciati del modello agli obiettivi del PEI. Si stampa su un foglio a parte." />@endif</div></x-scheda>
        @if ($modifica)<button class="btn btn-primary">Salva</button>@endif
    </fieldset></form>
</x-layout>
